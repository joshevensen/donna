<?php

namespace App\Evals;

use App\Enums\EvalCaseStatus;
use App\Enums\EvalKind;
use App\Enums\MessageAuthor;
use App\Enums\MessageSource;
use App\Enums\MessageStatus;
use App\Models\EvalCase;
use App\Models\EvalPair;
use App\Models\Message;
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
