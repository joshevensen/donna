<?php

namespace App\Integrations\GitHub\Jobs;

use App\Integrations\GitHub\RateLimited;
use App\Models\Integration;
use Illuminate\Support\Str;
use Throwable;

/**
 * What every GitHub sync job has in common: it waits out the rate limit
 * instead of failing on it, and when it does give up, after three real
 * errors, the integration is marked failing so Donna can say so.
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
            $this->failureLabel().': '.Str::limit($exception?->getMessage() ?? 'it stopped without saying why', 300),
        );
    }
}
