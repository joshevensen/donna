<?php

namespace App\Memory\Context;

use App\Models\Fact;

/**
 * An active fact that retrieval surfaced. Its superseded predecessors ride
 * along on the model's `predecessors` relation.
 */
final readonly class RelatedFact
{
    /**
     * @param  list<string>  $why  How retrieval found it: by meaning, by words, and whether a link boosted it.
     */
    public function __construct(
        public Fact $fact,
        public float $score,
        public array $why = [],
    ) {}
}
