<?php

namespace App\Actions;

use App\Actions\Contracts\Executor;
use App\Actions\Executors\DecideCharacter;
use App\Actions\Executors\ForgetFact;
use App\Actions\Executors\GoOnCodeTask;
use App\Actions\Executors\GrantTrust;
use App\Actions\Executors\MarkCodeTaskReady;
use App\Actions\Executors\Retired;
use App\Actions\Executors\SetModel;
use App\Actions\Executors\StartEvalRun;
use App\Actions\Executors\StopCodeTask;
use App\Enums\ActionStatus;
use App\Enums\ActionTier;
use App\Enums\ActionType;
use App\Integrations\GitHub\Writes\PostComment;
use App\Models\Action;
use App\Models\Message;
use App\Models\Repository;
use App\Models\TrustGrant;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

/**
 * The one service every action goes through. Graduated Autonomy is enforced
 * here, on the server, in code: a tool never changes anything outside Donna
 * itself. It proposes an action, and this decides whether it runs now or
 * waits for Josh's tap. The model has no way to approve.
 *
 * - What stays inside Donna (`once`) runs at once and is logged.
 * - What reaches outside (`propose`) runs at once only under trust Josh has
 *   granted with a tap; otherwise it waits as `pending`.
 * - An approval (`approve`) runs the stored payload exactly once: the row is
 *   marked `executing` before anything is sent, and an unclear result ends
 *   as `failed`, never retried.
 */
class Actions
{
    /**
     * Kept in a failed action's `result.outcome`: nobody knows whether it
     * happened. The card says so, and it is never sent again without a tap.
     */
    public const string UNKNOWN = 'unknown';

    /**
     * Kept in a failed action's `result.outcome`: the reply it was proposed
     * in failed for good, so Josh never saw its card.
     */
    public const string ABANDONED = 'abandoned';

    public function __construct(
        private ReplyAttempt $attempt,
        private Trust $trust,
    ) {}

    /**
     * Make a change inside Donna and log it, once per reply.
     *
     * The change is the closure. It returns a `Change` when it changed
     * something, which is then logged as done; or a sentence when it was
     * refused or changed nothing, which is not logged. An operation
     * identical to one an earlier attempt at this reply already made is
     * skipped and reported as already done.
     *
     * @param  list<mixed>|array<string, mixed>  $operation  What identifies it within the reply: the tool's name and arguments.
     * @param  Closure(): (Change|string)  $change
     */
    public function once(ActionType $type, array $operation, Closure $change): string
    {
        $hash = self::hash([$type->value, $operation]);

        return DB::transaction(function () use ($type, $hash, $change): string {
            $done = $this->attempt->alreadyDid($hash);

            if ($done !== null) {
                return "Already done earlier in this reply ({$done->summary}); not done again.";
            }

            $changed = $change();

            if (is_string($changed)) {
                return $changed;
            }

            $this->record($type, $changed, $hash);

            return $changed->message;
        });
    }

    /**
     * Log something that has just been done, in the same transaction that did it.
     */
    public function record(ActionType $type, Change $change, ?string $operationHash = null): Action
    {
        if (self::carriedOutBy($type) !== null) {
            throw new LogicException("{$type->value} can wait for Josh's tap: it has to be proposed, not recorded.");
        }

        return Action::create([
            ...$this->attributes($type, $change->summary, $change->payload, $change->repository, $operationHash),
            'status' => ActionStatus::Executed,
            'autonomous' => true,
            'decided_at' => now(),
            'executed_at' => now(),
        ]);
    }

    /**
     * Propose something that may need Josh's tap. It runs now if it is
     * allowed to; otherwise it waits. Either way the action that comes back
     * says where it stands. A sentence comes back when it was refused
     * before anything was stored.
     *
     * @param  array<string, mixed>  $payload  Exactly what will be done. Never a credential.
     * @param  int|null  $replaces  A pending action this is a changed draft of.
     */
    public function propose(ActionType $type, string $summary, array $payload, ?Repository $repository = null, ?int $replaces = null, bool $mustAsk = false): Action|string
    {
        $operationHash = self::hash([$type->value, $repository?->id, $payload]);

        [$action, $grant] = DB::transaction(function () use ($type, $summary, $payload, $repository, $replaces, $mustAsk, $operationHash): array {
            // A retried reply proposes the same thing again; it is the same proposal.
            $earlier = $this->attempt->alreadyDid($operationHash);

            if ($earlier !== null) {
                return [$earlier->refresh(), false];
            }

            $attributes = $this->attributes($type, $summary, $payload, $repository, $operationHash);

            // Serialized, so two proposals can't both squeeze under the cap.
            DB::select('select pg_advisory_xact_lock(?)', [crc32('donna:actions:pending')]);

            // The same thing is already waiting: its card is the one to tap. A card that
            // waits is never run by proposing it again, whatever has changed since.
            $waiting = Action::query()->pending()
                ->where('type', $type)
                ->where('repository_id', $repository?->id)
                ->where('payload_hash', $attributes['payload_hash'])
                ->first();

            if ($waiting !== null && $waiting->id !== $replaces) {
                return [$waiting, false];
            }

            $replaced = null;

            if ($replaces !== null) {
                $replaced = Action::query()->lockForUpdate()->find($replaces);

                $refusal = match (true) {
                    $replaced === null || $replaced->type !== $type => "Action #{$replaces} isn't a waiting {$type->value} to replace. Propose this without `replaces`.",
                    ! $replaced->isPending() => "Action #{$replaces} isn't waiting any more ({$replaced->status->value}), so there is nothing to replace. Propose this without `replaces` if Josh still wants it.",
                    // A changed draft is for the same thing in the same place. Anything else would let one card quietly knock out another.
                    $replaced->repository_id !== $repository?->id || ($replaced->payload['number'] ?? null) !== ($payload['number'] ?? null) => "Action #{$replaces} is about something else ({$replaced->summary}), so this can't replace it. Propose this without `replaces`.",
                    default => null,
                };

                if ($refusal !== null) {
                    return [$refusal, false];
                }

                $replaced->update(['status' => ActionStatus::Superseded, 'decided_at' => now()]);
            }

            $attributes['supersedes_id'] = $replaced?->id;

            // Whether it may run now is decided before the cap: what doesn't wait is never held up by what does.
            $grant = $mustAsk ? false : $this->mayRunNow((new Action($attributes))->setRelation('repository', $repository));

            if ($grant === false && Action::query()->pending()->count() >= config('donna.actions.max_pending')) {
                return [config('donna.actions.max_pending').' approvals are already waiting for Josh, which is the most there can be. Nothing was proposed. '
                    .'Tell him so: he can approve or decline some, or type /decline to clear them all.', false];
            }

            return [Action::create($attributes), $grant];
        });

        if (is_string($action) || $grant === false) {
            return $action;
        }

        return $this->run($action, autonomous: true, grantId: $grant instanceof TrustGrant ? $grant->id : null);
    }

    /**
     * Whether a new proposal runs now, without a tap: the grant that lets
     * it, true when it needs none, false when it has to wait.
     */
    private function mayRunNow(Action $proposed): TrustGrant|bool
    {
        // Spending money waits for his tap, every time; no word or trust stands in for it.
        if ($proposed->tier === ActionTier::Spending) {
            return false;
        }

        // On Josh's word, unless this reply read text from outside. Saying no to something never waits.
        if ($proposed->tier === ActionTier::Permanent) {
            return ! $proposed->read_outside_text || ($proposed->payload['approved'] ?? null) === false;
        }

        if ($proposed->tier !== ActionTier::External || $this->spentForThisReply() || $this->leftUnknown($proposed)) {
            return false;
        }

        return $this->trust->covering($proposed) ?? false;
    }

    /**
     * Whether this reply has already done as much outside Donna, without
     * asking, as one reply may. Past that the rest wait for a tap, so text
     * she read can't have her post everywhere at once.
     */
    private function spentForThisReply(): bool
    {
        $reply = $this->attempt->reply();

        return $reply !== null && Action::query()
            ->where('message_id', $reply->id)
            ->where('tier', ActionTier::External)
            ->where('autonomous', true)
            ->count() >= config('donna.actions.autonomous_per_reply');
    }

    /**
     * Whether something of this kind, on the same issue, was lately sent
     * with its outcome left unknown. It may have gone through, so nothing
     * like it goes out again on her own, however it is worded.
     */
    private function leftUnknown(Action $proposed): bool
    {
        return Action::query()
            ->where('type', $proposed->type)
            ->where('repository_id', $proposed->repository_id)
            ->where('status', ActionStatus::Failed)
            ->where('result->outcome', self::UNKNOWN)
            ->where('decided_at', '>=', now()->subDay())
            ->get(['id', 'payload'])
            ->contains(fn (Action $earlier): bool => ($earlier->payload['number'] ?? null) === ($proposed->payload['number'] ?? null));
    }

    /**
     * Josh's tap. Runs a pending action's stored payload, once. A second
     * tap, or a tap on something already declined or replaced, returns the
     * action as it stands and runs nothing.
     */
    public function approve(Action $action): Action
    {
        return $this->run($action, autonomous: false);
    }

    /**
     * Josh's tap on Decline. The action is dropped; nothing ran.
     */
    public function decline(Action $action): Action
    {
        return DB::transaction(function () use ($action): Action {
            $locked = Action::query()->lockForUpdate()->findOrFail($action->id);

            if ($locked->isPending()) {
                $this->drop($locked);
            }

            return $locked;
        });
    }

    /**
     * Decline everything that is waiting, at once: the `/decline` command.
     * A tightening, so it needs no confirmation.
     */
    public function declineAll(): int
    {
        return DB::transaction(function (): int {
            $pending = Action::query()->pending()->with('repository')->lockForUpdate()->get();

            $pending->each($this->drop(...));

            return $pending->count();
        });
    }

    /**
     * A reply failed for good: whatever it had proposed and Josh hasn't
     * answered goes with it, since its card would sit under a reply that
     * was never written. Not a decline: it says nothing about her judgment,
     * and it isn't shown as a card if the reply is tried again.
     */
    public function abandon(Message $reply): void
    {
        DB::transaction(function () use ($reply): void {
            $pending = Action::query()->pending()->where('message_id', $reply->id)->with('repository')->lockForUpdate()->get();

            foreach ($pending as $action) {
                $action->update([
                    'status' => ActionStatus::Failed,
                    'error' => 'The reply this was part of failed, so it was never shown. Ask again.',
                    'result' => ['outcome' => self::ABANDONED],
                    'decided_at' => now(),
                ]);

                // He never saw the question, so it doesn't count as having been put to him.
                if ($action->type === ActionType::TrustGrant && $action->repository !== null) {
                    $this->trust->withdrawOffer(ActionType::from($action->payload['action_type']), $action->repository);
                }
            }
        });
    }

    /**
     * Close any action that has been `executing` too long. The process that
     * was running it died partway, so nobody knows whether it happened: it
     * ends as failed and "unknown", and is never sent again.
     */
    public function settle(): int
    {
        $stuck = Action::query()
            ->where('status', ActionStatus::Executing)
            ->where('decided_at', '<', now()->subMinutes(config('donna.actions.settle_after_minutes')))
            ->get();

        return $stuck->filter(fn (Action $action): bool => Action::query()
            ->whereKey($action->id)
            ->where('status', ActionStatus::Executing)
            ->update([
                'status' => ActionStatus::Failed,
                'error' => $this->executor($action->type)->unknown(),
                'result' => json_encode(['outcome' => self::UNKNOWN]),
                'updated_at' => now(),
            ]) === 1)->count();
    }

    /**
     * The one path by which anything that can wait ever runs, whether Josh
     * tapped or trust allowed it.
     */
    private function run(Action $action, bool $autonomous, ?int $grantId = null): Action
    {
        // Claimed under a lock and saved as `executing` before anything is sent: whatever
        // happens next, a second tap finds it no longer pending and runs nothing.
        [$claimed, $executor] = DB::transaction(function () use ($action, $autonomous, $grantId): array {
            $locked = Action::query()->lockForUpdate()->findOrFail($action->id);

            if (! $locked->isPending()) {
                return [$locked, null];
            }

            $executor = $this->executor($locked->type);

            // An approval never expires, so what it is about may be gone by now.
            $stale = $executor->stale($locked);

            $locked->update([
                'status' => $stale === null ? ActionStatus::Executing : ActionStatus::Failed,
                'error' => $stale === null ? null : self::plain($stale),
                'decided_at' => now(),
                'autonomous' => $autonomous,
                'trust_grant_id' => $grantId,
            ]);

            return [$locked, $stale === null ? $executor : null];
        });

        if ($executor === null) {
            return $claimed;
        }

        try {
            $result = $executor->execute($claimed);

            $claimed->update(['status' => ActionStatus::Executed, 'result' => $result, 'executed_at' => now()]);
        } catch (ActionUnclear $unclear) {
            $claimed->update(['status' => ActionStatus::Failed, 'error' => self::plain($unclear->getMessage()), 'result' => ['outcome' => self::UNKNOWN]]);
        } catch (ActionFailed $failed) {
            $claimed->update(['status' => ActionStatus::Failed, 'error' => self::plain($failed->getMessage())]);
        } catch (Throwable $exception) {
            // The answer was lost, or something broke after the call began. It may have
            // happened, so it is never sent again.
            Log::warning('An action ended without a clear result.', ['action_id' => $claimed->id, 'exception' => $exception::class]);

            $claimed->update(['status' => ActionStatus::Failed, 'error' => $executor->unknown(), 'result' => ['outcome' => self::UNKNOWN]]);
        }

        return $claimed;
    }

    private function drop(Action $action): void
    {
        $action->update(['status' => ActionStatus::Declined, 'decided_at' => now()]);

        // Saying no to the card is saying no to the offer.
        if ($action->type === ActionType::TrustGrant && $action->repository !== null) {
            $this->trust->decline(ActionType::from($action->payload['action_type']), $action->repository);
        }
    }

    /**
     * What carries out each kind of action that can wait for a tap.
     */
    private function executor(ActionType $type): Executor
    {
        return resolve(self::carriedOutBy($type) ?? throw new LogicException("{$type->value} doesn't wait for a tap: it is recorded as it happens."));
    }

    /**
     * @return class-string<Executor>|null Null for a type that never waits: it is recorded as it happens.
     */
    private static function carriedOutBy(ActionType $type): ?string
    {
        return match ($type) {
            ActionType::GitHubComment => PostComment::class,
            // Retired in Phase 6: a card still waiting from before can only be refused.
            ActionType::GitHubIssueCreate, ActionType::GitHubLabel => Retired::class,
            ActionType::TrustGrant => GrantTrust::class,
            ActionType::MemoryForget => ForgetFact::class,
            ActionType::CharacterDecide => DecideCharacter::class,
            ActionType::CodeTaskReady => MarkCodeTaskReady::class,
            ActionType::CodeTaskGo => GoOnCodeTask::class,
            ActionType::CodeTaskStop => StopCodeTask::class,
            ActionType::EvalRun => StartEvalRun::class,
            ActionType::ModelSet => SetModel::class,
            default => null,
        };
    }

    /**
     * What every action row starts with.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function attributes(ActionType $type, string $summary, array $payload, ?Repository $repository, ?string $operationHash): array
    {
        return [
            'type' => $type,
            'tier' => $type->tier(),
            'repository_id' => $repository?->id,
            'summary' => Str::limit(Str::squish($summary), 300),
            'payload' => $payload,
            'payload_hash' => self::hash($payload),
            'message_id' => $this->attempt->reply()?->id,
            'operation_hash' => $operationHash,
            // Outside a reply nothing is known about what was read, so the careful answer is assumed.
            'read_outside_text' => $this->attempt->reply() === null || $this->attempt->hasReadOutsideText(),
            'proposed_at' => now(),
        ];
    }

    /**
     * A reason short and plain enough for the card.
     */
    private static function plain(string $reason): string
    {
        return Str::limit(Str::squish($reason), 400);
    }

    /**
     * @param  array<mixed>  $value
     */
    private static function hash(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR));
    }
}
