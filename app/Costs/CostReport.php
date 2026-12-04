<?php

namespace App\Costs;

use App\Enums\CostPeriod;
use App\Enums\CostPurpose;
use App\Models\Cost;
use Carbon\CarbonImmutable;

/**
 * "What did you cost me this month?" answered by a query. Periods follow
 * Josh's calendar, not UTC.
 *
 * A code run is drawn from the Max subscription, and nothing reports its
 * tokens or dollars, so it is counted in runs and minutes, never as $0 of
 * model calls.
 */
class CostReport
{
    /**
     * @return array{
     *     period: string,
     *     from: string|null,
     *     until: string,
     *     total_usd: string,
     *     calls: int,
     *     web_searches: int,
     *     by_purpose: array<string, array{usd: string, calls: int}>,
     *     code_runs: int,
     *     code_run_minutes: int,
     * }
     */
    public function for(CostPeriod $period): array
    {
        [$from, $until] = $period->bounds(CarbonImmutable::now(config('donna.timezone')));

        $inPeriod = fn () => Cost::query()
            ->toBase()
            ->when($from, fn ($query) => $query->where('created_at', '>=', $from->utc()))
            ->where('created_at', '<', $until->utc());

        $rows = $inPeriod()
            ->where('purpose', '!=', CostPurpose::CodeRun->value)
            ->groupByRaw('rollup(purpose)')
            ->selectRaw('purpose, grouping(purpose) as is_total, count(*) as calls')
            ->selectRaw('coalesce(sum(usd), 0) as usd, coalesce(sum(web_search_requests), 0) as web_searches')
            ->get();

        $total = $rows->firstWhere('is_total', 1);

        // A run that never reported its end has no duration: counted as a run, not in the minutes.
        $runs = $inPeriod()
            ->where('purpose', CostPurpose::CodeRun->value)
            ->selectRaw('count(*) as runs, coalesce(sum(duration_seconds), 0) as seconds')
            ->first();

        return [
            'period' => $period->value,
            'from' => $from?->toDateString(),
            'until' => $until->subDay()->toDateString(),
            'total_usd' => number_format((float) ($total->usd ?? 0), 2, '.', ''),
            'calls' => (int) ($total->calls ?? 0),
            'web_searches' => (int) ($total->web_searches ?? 0),
            'by_purpose' => $rows->where('is_total', 0)->sortBy('purpose')->mapWithKeys(fn (object $row): array => [
                $row->purpose => [
                    'usd' => number_format((float) $row->usd, 2, '.', ''),
                    'calls' => (int) $row->calls,
                ],
            ])->all(),
            'code_runs' => (int) ($runs->runs ?? 0),
            'code_run_minutes' => (int) round(((int) ($runs->seconds ?? 0)) / 60),
        ];
    }

    /**
     * Just the total for a period, as dollars: one query, cheap enough for the app's poll.
     */
    public function totalUsd(CostPeriod $period): string
    {
        [$from, $until] = $period->bounds(CarbonImmutable::now(config('donna.timezone')));

        $total = Cost::query()
            ->when($from, fn ($query) => $query->where('created_at', '>=', $from->utc()))
            ->where('created_at', '<', $until->utc())
            ->sum('usd');

        return number_format((float) $total, 2, '.', '');
    }
}
