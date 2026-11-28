<?php

namespace App\Memory\Context;

use App\Models\FileChunk;

/**
 * A piece of a kept file that retrieval surfaced, with its file loaded.
 */
final readonly class RelatedChunk
{
    /**
     * @param  list<string>  $why  How retrieval found it: by meaning, by words, and whether a link boosted it.
     */
    public function __construct(
        public FileChunk $chunk,
        public float $score,
        public array $why = [],
    ) {}
}
