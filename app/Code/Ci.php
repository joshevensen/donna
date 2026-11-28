<?php

namespace App\Code;

use App\Enums\CiResult;
use App\Models\Check;
use Illuminate\Database\Eloquent\Collection;

/**
 * Works out a pull request's CI from its checks. Only checks on the current
 * head commit count, and only the latest run of each check name: a failure
 * from before the last push, or a run that was re-run to green, can't make a
 * pull request look red.
 */
class Ci
{
    /**
     * The latest run of each check on the head commit, by name.
     *
     * @param  iterable<Check>  $checks
     * @return Collection<int, Check>
     */
    public static function current(iterable $checks, ?string $headSha): Collection
    {
        return Collection::make($checks)
            ->filter(fn (Check $check): bool => $headSha !== null && $check->sha === $headSha)
            ->sortBy(fn (Check $check): array => [$check->started_at?->getTimestamp() ?? 0, $check->id])
            ->keyBy('name')
            ->sortKeys()
            ->values();
    }

    /**
     * Failing if any current check failed, running if any is still going,
     * passing if there are checks and none of that, none if there are none.
     *
     * @param  iterable<Check>  $checks
     */
    public static function result(iterable $checks, ?string $headSha): CiResult
    {
        $current = self::current($checks, $headSha);

        return match (true) {
            $current->isEmpty() => CiResult::None,
            $current->contains(fn (Check $check): bool => $check->hasFailed()) => CiResult::Failing,
            $current->contains(fn (Check $check): bool => $check->isRunning()) => CiResult::Running,
            default => CiResult::Passing,
        };
    }
}
