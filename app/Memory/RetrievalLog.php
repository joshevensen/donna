<?php

namespace App\Memory;

use App\Memory\Context\Memory;
use App\Memory\Context\RelatedChunk;
use App\Memory\Context\RelatedExchange;
use App\Memory\Context\RelatedFact;
use App\Memory\Context\RelatedSource;

/**
 * Notes what retrieval considered while one context is built, so a snapshot
 * can say, for every candidate, whether it reached Donna and if not why not:
 * cut by the kind's limit, or dropped when the memory block was fitted to
 * its budget. Holds only IDs and scores, never text. One log per build.
 */
class RetrievalLog
{
    public const string KEPT = 'kept';

    public const string CUT_BY_LIMIT = 'cut_by_limit';

    public const string DROPPED_BY_BUDGET = 'dropped_by_budget';

    /**
     * @var array<string, array{scores: array<int, float>, why: array<int, list<string>>, boost: string}>
     */
    private array $considered = [];

    /**
     * @var array<string, list<int>>|null Null until the limits have been applied.
     */
    private ?array $limited = null;

    /**
     * Note a search's ranked candidates, after the project boost.
     *
     * @param  array<int, float>  $scores  Keyed by candidate ID, best first.
     * @param  array<int, list<string>>  $why  How each was found, keyed the same way.
     * @param  string  $boost  The word `why` uses when a link boosted a candidate.
     */
    public function consider(string $kind, array $scores, array $why, string $boost): void
    {
        $this->considered[$kind] = compact('scores', 'why', 'boost');
    }

    /**
     * Note what survived each kind's limit, before the budget trims it.
     */
    public function limited(Memory $memory): void
    {
        $this->limited = $this->keptIds($memory);
    }

    /**
     * Every candidate, best first, with how it was found and what became of it.
     *
     * Null when the limits were never noted: a snapshot that would label budget drops as limit cuts is worse than none.
     *
     * @return array<string, list<array{id: int, score: float, found_by: list<string>, project_boost: bool, outcome: string}>>|null
     */
    public function snapshot(Memory $kept): ?array
    {
        if ($this->limited === null) {
            return null;
        }

        $final = $this->keptIds($kept);
        $snapshot = [];

        foreach (['exchanges', 'facts', 'chunks', 'sources'] as $kind) {
            $considered = $this->considered[$kind] ?? ['scores' => [], 'why' => [], 'boost' => ''];

            $snapshot[$kind] = collect($considered['scores'])
                ->map(fn (float $score, int $id): array => [
                    'id' => $id,
                    'score' => round($score, 6),
                    'found_by' => array_values(array_intersect($considered['why'][$id] ?? [], ['meaning', 'words'])),
                    'project_boost' => in_array($considered['boost'], $considered['why'][$id] ?? [], true),
                    'outcome' => match (true) {
                        in_array($id, $final[$kind] ?? [], true) => self::KEPT,
                        in_array($id, $this->limited[$kind] ?? [], true) => self::DROPPED_BY_BUDGET,
                        default => self::CUT_BY_LIMIT,
                    },
                ])
                ->values()
                ->all();
        }

        return $snapshot;
    }

    /**
     * The candidate IDs a memory block holds, per kind. An exchange holds
     * both of its messages: a search may have matched either half.
     *
     * @return array<string, list<int>>
     */
    private function keptIds(Memory $memory): array
    {
        return [
            'exchanges' => $memory->exchanges
                ->flatMap(fn (RelatedExchange $related): array => array_filter([$related->message->id, $related->reply?->id]))
                ->all(),
            'facts' => $memory->facts->map(fn (RelatedFact $related): int => $related->fact->id)->all(),
            'chunks' => $memory->chunks->map(fn (RelatedChunk $related): int => $related->chunk->id)->all(),
            'sources' => $memory->sources->map(fn (RelatedSource $related): int => $related->chunk->id)->all(),
        ];
    }
}
