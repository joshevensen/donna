<?php

namespace App\Memory;

/**
 * What a hybrid search found: each row's fused score, best first, and which
 * of the two searches found it, so a source can say why it was picked.
 */
final readonly class Matches
{
    /**
     * @param  array<int, float>  $scores  Keyed by row ID, best first.
     * @param  list<int>  $byMeaning  IDs the embedding search found.
     * @param  list<int>  $byWords  IDs the full-text search found.
     */
    public function __construct(
        public array $scores,
        public array $byMeaning = [],
        public array $byWords = [],
    ) {}

    /**
     * How a row matched: by meaning, by words, or both.
     *
     * @return list<string>
     */
    public function how(int $id): array
    {
        return array_values(array_filter([
            in_array($id, $this->byMeaning, true) ? 'meaning' : null,
            in_array($id, $this->byWords, true) ? 'words' : null,
        ]));
    }
}
