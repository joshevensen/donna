<?php

namespace App\Memory\Context;

use App\Models\Message;

/**
 * A past message of Josh's that retrieval surfaced, with the reply it got.
 */
final readonly class RelatedExchange
{
    /**
     * @param  list<string>  $why  How retrieval found it: by meaning, by words, and whether a link boosted it.
     */
    public function __construct(
        public Message $message,
        public ?Message $reply,
        public float $score,
        public array $why = [],
    ) {}
}
