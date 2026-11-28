<?php

namespace App\Integrations\GitHub\Jobs;

use App\Integrations\GitHub\RateLimited;
use App\Models\Integration;
use Illuminate\Support\Str;
use Throwable;

/**
 * What every GitHub sync job has in common: it waits out the rate limit
 * instead of failing on it, and when it does give up, after three real
 * errors, the integration is marked failing so Donna can say so. A failure
 * is filed under what failed, and cleared when that same thing next works.
 */
trait SyncsGitHub
{
    /**
     * Waiting for the rate limit to reset counts as an attempt, so the real
     * limit on retries is the number of exceptions.
     */
    public int $tries = 60;

    public int $maxExceptions = 3;

    public int $timeout = 600;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 300];
    }

    /**
     * What was being done, for the line Donna is given when it fails.
     */
    abstract protected function failureLabel(): string;

    /**
     * What a failure is filed under ("repository:12"), so the same thing
     * succeeding later clears it and nothing else does.
     */
    abstract protected function failureKey(): string;

    /**
     * The work finished: whatever was wrong with this one thing is over.
     */
    protected function healthy(): void
    {
        Integration::github()?->markHealthy($this->failureKey());
    }

    /**
     * Run the work, putting the job back until the reset if GitHub's allowance is spent.
     */
    protected function mindingTheLimit(callable $work): void
    {
        try {
            $work();
        } catch (RateLimited $limited) {
            $this->release($limited->seconds());
        }
    }

    /**
     * Out of retries. The reason is kept in plain words: never a stack trace.
     */
    public function failed(?Throwable $exception): void
    {
        Integration::github()?->markFailing(
            $this->failureKey(),
            $this->failureLabel().': '.Str::limit($exception?->getMessage() ?? 'it stopped without saying why', 300),
        );
    }
}
