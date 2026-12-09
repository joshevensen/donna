<?php

namespace App\Evals;

use App\Enums\CostPurpose;
use App\Enums\EvalCaseStatus;
use App\Enums\EvalChoice;
use App\Enums\EvalKind;
use App\Enums\EvalSignal;
use App\Enums\EvalVerdict;
use App\Enums\MessageAuthor;
use App\Enums\MessageSource;
use App\Enums\MessageStatus;
use App\Models\EvalCase;
use App\Models\EvalPair;
use App\Models\Message;
use App\Models\Trace;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What eval mode has waiting for Josh, and switching the mode. The queue,
 * its order and what is recorded are all here, in code; Donna only says it.
 */
class Review
{
    /**
     * How many candidates wait, by kind, and how many blind pairs.
     *
     * @return array{candidates: array<string, int>, pairs: int}
     */
    public function waiting(): array
    {
        $candidates = EvalCase::query()
            ->where('status', EvalCaseStatus::Candidate)
            ->selectRaw('kind, count(*) as total')
            ->groupBy('kind')
            ->pluck('total', 'kind')
            ->map(fn (mixed $total): int => (int) $total);

        return [
            'candidates' => collect(EvalKind::cases())
                ->mapWithKeys(fn (EvalKind $kind): array => [$kind->value => $candidates[$kind->value] ?? 0])
                ->filter()
                ->all(),
            'pairs' => EvalPair::query()->waiting()->count(),
        ];
    }

    /**
     * Turn eval mode on or off. Turning it on posts one bordered message from
     * Donna saying what is waiting, written here by code; turning it off, or
     * on when it already was, posts nothing.
     */
    public function switch(User $user, bool $on): ?Message
    {
        return DB::transaction(function () use ($user, $on): ?Message {
            $was = (bool) User::query()->whereKey($user->id)->lockForUpdate()->value('eval_mode');

            $user->forceFill(['eval_mode' => $on])->save();

            return $on && ! $was ? Message::create([
                'author' => MessageAuthor::Donna,
                'body' => $this->greeting(),
                'source' => MessageSource::Web,
                'status' => MessageStatus::Complete,
                'meta' => ['eval' => true],
            ]) : null;
        });
    }

    /**
     * What she says on entering: the queue, in a line or two.
     */
    public function greeting(): string
    {
        ['candidates' => $candidates, 'pairs' => $pairs] = $this->waiting();

        $total = array_sum($candidates);

        $kinds = collect($candidates)
            ->map(fn (int $count, string $kind): string => $count.' '.self::noun(EvalKind::from($kind), $count))
            ->values()
            ->all();

        $waiting = array_filter([
            $total === 0 ? null : ($total === 1 ? '1 candidate' : "{$total} candidates").' ('.self::sentence($kinds).')',
            $pairs === 0 ? null : ($pairs === 1 ? '1 blind pair' : "{$pairs} blind pairs"),
        ]);

        $queue = $waiting === []
            ? 'Nothing is waiting for review.'
            : self::sentence(array_values($waiting)).' '.($total + $pairs === 1 ? 'is' : 'are').' waiting.';

        return "Eval mode. {$queue} Nothing said here becomes memory. Type /eval or tell me you're done to leave.";
    }

    /**
     * The next candidate to show: the strongest signal first, then the
     * oldest, so nothing is skipped forever by newer finds.
     */
    public function nextCase(): ?EvalCase
    {
        return EvalCase::query()
            ->where('status', EvalCaseStatus::Candidate)
            ->with(['message.inReplyTo', 'message.reply', 'fact.sourceMessage', 'fact.supersededBy'])
            ->get()
            ->sortBy([fn (EvalCase $a, EvalCase $b): int => $b->signal->rank() <=> $a->signal->rank(), ['id', 'asc']])
            ->first();
    }

    /**
     * The oldest blind pair waiting for a pick.
     */
    public function nextPair(): ?EvalPair
    {
        return EvalPair::query()->waiting()->with(['a', 'b', 'case.message.inReplyTo'])->oldest('id')->first();
    }

    /**
     * Josh's verdict on a case. Skipping one retires it: it was not worth a place.
     *
     * @param  list<string>|null  $topics  For a bad tagging: the topics it should have had.
     */
    public function judge(EvalCase $case, EvalVerdict $verdict, ?string $note, ?array $topics): void
    {
        $case->update([
            'status' => $verdict === EvalVerdict::Skipped ? EvalCaseStatus::Retired : EvalCaseStatus::Active,
            'verdict' => $verdict,
            'note' => $note,
            'expected' => $case->kind === EvalKind::Tagging && $verdict === EvalVerdict::Bad ? ['topics' => array_values($topics ?? [])] : $case->expected,
            'reviewed_at' => now(),
        ]);
    }

    public function pick(EvalPair $pair, EvalChoice $choice): void
    {
        $pair->update(['choice' => $choice, 'chosen_at' => now()]);
    }

    /**
     * A case Josh writes: what he would say and what a good reply does. It
     * is replayed on her latest ordinary reply's first request, with the
     * conversation replaced by his one message, so it carries her character,
     * his profile and her tools as they are now. Null when she has no reply
     * recent enough to build on.
     */
    public function add(string $said, string $rule): ?EvalCase
    {
        $latest = Trace::query()
            ->with('trigger')
            ->where('purpose', CostPurpose::Reply)
            ->where('trigger_type', 'message')
            ->whereNull('error')
            ->whereNotNull('request')
            ->latest('id')
            ->get()
            ->first(fn (Trace $trace): bool => $trace->trigger instanceof Message && ! $trace->trigger->isEval());

        if ($latest === null) {
            return null;
        }

        $first = Trace::query()->with('cost')->where('invocation_id', $latest->invocation_id)->whereNotNull('request')->oldest('id')->first() ?? $latest;

        return EvalCase::create([
            'kind' => EvalKind::Reply,
            'status' => EvalCaseStatus::Active,
            'signal' => EvalSignal::Manual,
            'note' => $rule,
            'expected' => ['said' => $said, 'rule' => $rule],
            'requests' => ['first' => [...$first->request, 'messages' => [['role' => 'user', 'content' => $said]]]],
            'original_model' => $first->model,
            // The system prompt and tools are most of a reply's input; the turns it no longer has are not.
            'input_tokens' => $first->cost->input_tokens ?? 0,
            'output_tokens' => $first->cost->output_tokens ?? 0,
            'replayable' => true,
            'reviewed_at' => now(),
        ]);
    }

    private static function noun(EvalKind $kind, int $count): string
    {
        return match ($kind) {
            EvalKind::Reply => $count === 1 ? 'reply' : 'replies',
            EvalKind::Tagging => $count === 1 ? 'tagging' : 'taggings',
            EvalKind::Extraction => $count === 1 ? 'extracted fact' : 'extracted facts',
        };
    }

    /**
     * @param  list<string>  $parts
     */
    private static function sentence(array $parts): string
    {
        return count($parts) < 2 ? implode('', $parts) : implode(', ', array_slice($parts, 0, -1)).' and '.end($parts);
    }
}
