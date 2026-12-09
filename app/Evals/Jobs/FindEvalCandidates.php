<?php

namespace App\Evals\Jobs;

use App\Conversation\Bubbles;
use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Enums\EvalCaseStatus;
use App\Enums\EvalKind;
use App\Enums\EvalSignal;
use App\Enums\FactProvenance;
use App\Enums\MessageAuthor;
use App\Evals\Freezer;
use App\Models\Action;
use App\Models\EvalCase;
use App\Models\Fact;
use App\Models\Message;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Once a day, looks over what happened since the day before yesterday and
 * queues the outputs most worth Josh's look as candidates: replies he said
 * again, corrected or that came out oddly split, extracted facts that were
 * later superseded, and a small random sample of tagging and extraction so
 * a miss nobody noticed can still show. All of it is queries and code.
 *
 * At most `candidates_per_week` are kept a week, the strongest signals
 * first; the rest are dropped, and so is a candidate left unreviewed for
 * `candidate_days`. It also freezes the request of any active case still
 * without one (flagged before requests were kept), or marks it as not replayable.
 */
class FindEvalCandidates implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function handle(Freezer $freezer): void
    {
        $since = now()->subHours(config('donna.evals.look_back_hours'));

        $this->dropStale();
        $this->freezeActive($freezer);

        $found = $this->replies($since)
            ->concat($this->contradictedFacts($since))
            ->concat($this->samples())
            ->reject(fn (array $candidate): bool => $this->alreadyACase($candidate))
            ->unique(fn (array $candidate): string => $candidate['kind']->value.':'.($candidate['message']?->id ?? 'f'.$candidate['fact']->id))
            ->sortByDesc(fn (array $candidate): array => [$candidate['signal']->rank(), $candidate['at']->getTimestamp()])
            ->take($this->room());

        foreach ($found as $candidate) {
            EvalCase::create([
                'kind' => $candidate['kind'],
                'status' => EvalCaseStatus::Candidate,
                'signal' => $candidate['signal'],
                'message_id' => $candidate['message']?->id,
                'fact_id' => $candidate['fact']?->id,
                ...match ($candidate['kind']) {
                    EvalKind::Reply => $freezer->reply($candidate['message']),
                    EvalKind::Tagging => $freezer->tagging($candidate['message']),
                    EvalKind::Extraction => $freezer->extraction($candidate['fact']),
                },
            ]);
        }
    }

    /**
     * Her replies in the window, each with the strongest signal it shows.
     *
     * @return Collection<int, array{kind: EvalKind, signal: EvalSignal, message: Message, fact: null, at: Carbon}>
     */
    private function replies(Carbon $since): Collection
    {
        return Message::query()
            ->complete()
            ->outsideEval()
            ->where('author', MessageAuthor::Donna)
            ->whereNotNull('in_reply_to_id')
            ->where('created_at', '>=', $since)
            ->with('inReplyTo')
            ->oldest('id')
            ->get()
            ->map(function (Message $reply): ?array {
                $next = $this->nextFromJosh($reply);

                $signal = match (true) {
                    $next !== null && $this->ledToACorrection($next) => EvalSignal::Correction,
                    $next !== null && $this->saidAgain($reply, $next) => EvalSignal::Rephrase,
                    $this->oddlySplit($reply) => EvalSignal::OddSplit,
                    default => null,
                };

                return $signal === null ? null : $this->candidate(EvalKind::Reply, $signal, $reply, at: $reply->created_at);
            })
            ->filter()
            ->values();
    }

    /**
     * Facts extraction wrote that were superseded in the window: a later
     * word replaced them, so extraction may have got them wrong. (A
     * forgotten fact is deleted, words and all, so it can't be a case.)
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function contradictedFacts(Carbon $since): Collection
    {
        return Fact::query()
            ->where('provenance', FactProvenance::Extraction)
            ->whereNotNull('source_message_id')
            ->where('superseded_at', '>=', $since)
            ->oldest('id')
            ->get()
            ->map(fn (Fact $fact): array => $this->candidate(EvalKind::Extraction, EvalSignal::ContradictedFact, fact: $fact, at: $fact->superseded_at));
    }

    /**
     * A day's random sample: tagging (an exchange that started a topic is
     * `new_topic_weight` times as likely) and facts extraction wrote.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function samples(): Collection
    {
        $since = now()->subDay();
        $count = config('donna.evals.sampled_per_day');

        $tagged = Message::query()
            ->complete()
            ->outsideEval()
            ->where('author', MessageAuthor::Josh)
            ->where('created_at', '>=', $since)
            ->whereHas('topics')
            ->withExists(['topics as started_a_topic' => fn (Builder $query) => $query->whereColumn('topics.created_at', '>=', 'messages.created_at')])
            ->get();

        $tagging = $this->weightedPick($tagged, $count, fn (Message $message): int => $message->started_a_topic ? config('donna.evals.new_topic_weight') : 1)
            ->map(fn (Message $message): array => $this->candidate(EvalKind::Tagging, EvalSignal::Sampled, $message, at: $message->created_at));

        $extraction = Fact::query()
            ->where('provenance', FactProvenance::Extraction)
            ->whereNotNull('source_message_id')
            ->where('created_at', '>=', $since)
            ->inRandomOrder()
            ->limit($count)
            ->get()
            ->map(fn (Fact $fact): array => $this->candidate(EvalKind::Extraction, EvalSignal::Sampled, fact: $fact, at: $fact->created_at));

        return $tagging->concat($extraction);
    }

    /**
     * Josh's first message after her reply, outside eval mode.
     */
    private function nextFromJosh(Message $reply): ?Message
    {
        return Message::query()
            ->outsideEval()
            ->where('author', MessageAuthor::Josh)
            ->where('created_at', '>', $reply->created_at)
            ->oldest()
            ->oldest('id')
            ->first();
    }

    /**
     * She corrected or forgot a fact while answering his next message.
     */
    private function ledToACorrection(Message $next): bool
    {
        return Action::query()
            ->whereIn('type', [ActionType::MemoryCorrect, ActionType::MemoryForget])
            ->where('status', ActionStatus::Executed)
            ->whereIn('message_id', Message::query()->select('id')->where('in_reply_to_id', $next->id))
            ->exists();
    }

    /**
     * His next message, soon after her reply, says nearly what he had just said.
     */
    private function saidAgain(Message $reply, Message $next): bool
    {
        $before = $reply->inReplyTo;

        if ($before === null || $next->created_at->gt($reply->created_at->copy()->addMinutes(config('donna.evals.rephrase_minutes')))) {
            return false;
        }

        $similarity = DB::scalar(
            'select 1 - (a.embedding <=> b.embedding) from messages a, messages b where a.id = ? and b.id = ? and a.embedding is not null and b.embedding is not null',
            [$before->id, $next->id],
        );

        return $similarity !== null && (float) $similarity >= config('donna.evals.rephrase_similarity');
    }

    private function oddlySplit(Message $reply): bool
    {
        $bubbles = Bubbles::split($reply->body);

        if (count($bubbles) > config('donna.evals.odd_split_bubbles')) {
            return true;
        }

        return count($bubbles) > 1 && collect($bubbles)->contains(
            fn (string $bubble): bool => str_word_count($bubble) < config('donna.evals.odd_split_words'),
        );
    }

    /**
     * Anything already in the set, under review or retired, is never found again.
     *
     * @param  array<string, mixed>  $candidate
     */
    private function alreadyACase(array $candidate): bool
    {
        return EvalCase::query()
            ->where('kind', $candidate['kind'])
            ->when(
                $candidate['message'],
                fn (Builder $query, Message $message) => $query->where('message_id', $message->id),
                fn (Builder $query) => $query->where('fact_id', $candidate['fact']->id),
            )
            ->exists();
    }

    /**
     * How many more candidates this week's cap leaves room for.
     */
    private function room(): int
    {
        $found = EvalCase::query()
            ->whereNotIn('signal', [EvalSignal::Manual, EvalSignal::Flagged])
            ->where('created_at', '>=', now()->subWeek())
            ->count();

        return max(0, config('donna.evals.candidates_per_week') - $found);
    }

    private function dropStale(): void
    {
        EvalCase::query()
            ->where('status', EvalCaseStatus::Candidate)
            ->where('created_at', '<', now()->subDays(config('donna.evals.candidate_days')))
            ->delete();
    }

    /**
     * An active case without its request (flagged before requests were kept) gets
     * it from its traces while they last; past that it is kept, unreplayed.
     */
    private function freezeActive(Freezer $freezer): void
    {
        EvalCase::query()
            ->where('status', EvalCaseStatus::Active)
            ->whereNull('requests')
            ->where('replayable', true)
            ->with(['message.inReplyTo', 'fact.sourceMessage'])
            ->each(function (EvalCase $case) use ($freezer): void {
                $frozen = match (true) {
                    $case->kind === EvalKind::Reply && $case->message !== null => $freezer->reply($case->message),
                    $case->kind === EvalKind::Tagging && $case->message !== null => $freezer->tagging($case->message),
                    $case->kind === EvalKind::Extraction && $case->fact !== null => $freezer->extraction($case->fact),
                    default => ['replayable' => false],
                };

                // What Josh judged stays what it was when he judged it.
                if ($case->original_output !== null) {
                    unset($frozen['original_output']);
                }

                $case->update($frozen);
            });
    }

    /**
     * Up to `$count` items, each as likely as its weight.
     *
     * @template T
     *
     * @param  Collection<int, T>  $items
     * @param  callable(T): int  $weight
     * @return Collection<int, T>
     */
    private function weightedPick(Collection $items, int $count, callable $weight): Collection
    {
        // Efraimidis–Spirakis: each item's key is rand^(1/weight); the largest keys win.
        return $items
            ->sortByDesc(fn (mixed $item): float => (mt_rand(1, PHP_INT_MAX) / PHP_INT_MAX) ** (1 / max(1, $weight($item))))
            ->take($count)
            ->values();
    }

    /**
     * @return array{kind: EvalKind, signal: EvalSignal, message: ?Message, fact: ?Fact, at: Carbon}
     */
    private function candidate(EvalKind $kind, EvalSignal $signal, ?Message $message = null, ?Fact $fact = null, ?Carbon $at = null): array
    {
        return ['kind' => $kind, 'signal' => $signal, 'message' => $message, 'fact' => $fact, 'at' => $at ?? now()];
    }
}
