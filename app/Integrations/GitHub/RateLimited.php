<?php

namespace App\Integrations\GitHub;

use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * GitHub's hourly allowance is nearly spent, or it asked for a pause. Not a
 * failure: the work carries on after `until`.
 */
class RateLimited extends RuntimeException
{
    public function __construct(public readonly CarbonImmutable $until)
    {
        parent::__construct('GitHub\'s rate limit is nearly spent; waiting until '.$until->toIso8601String().'.');
    }

    /**
     * How long to wait before trying again, with a little slack.
     */
    public function seconds(): int
    {
        return max(30, (int) now()->diffInSeconds($this->until, absolute: false) + 15);
    }
}
