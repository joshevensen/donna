<?php

namespace App\Ai\Contracts;

use App\Enums\ActionType;

/**
 * Every tool Donna has says what it can change. A tool that changes
 * something records it through the action service, as one of these types;
 * a tool that only reads returns none. A test fails for a tool that doesn't
 * say, so a new tool can't skip the log.
 */
interface Classified
{
    /**
     * The kinds of action this tool takes. Empty for a tool that only reads.
     *
     * @return list<ActionType>
     */
    public static function changes(): array;
}
