<?php

namespace App\Evals;

use App\Enums\EvalKind;
use App\Enums\EvalResultStatus;
use App\Enums\EvalRunKind;
use App\Models\EvalPair;
use App\Models\EvalResult;
use App\Models\EvalRun;
use Illuminate\Support\Collection;

/**
 * After a weekly run, queues blind pairs for Josh: a reply case's output
 * this week against the last one it had, the cases the judge's score moved
 * most and then a few at random, so his picks see both what changed and
 * what didn't. Which side is this week's is drawn at random and never
 * shown. A pair left unpicked for `pair_days` is dropped.
 *
 * Only replies: they are what the judge scores, and his picks check it.
 */
class PairPicker
{
    public function pick(EvalRun $run): void
    {
        EvalPair::query()->waiting()->where('created_at', '<', now()->subDays(config('donna.evals.pair_days')))->delete();

        if ($run->kind !== EvalRunKind::Weekly) {
            return;
        }

        $candidates = $this->candidates($run);
        $total = config('donna.evals.pairs_per_run');
        $random = min(config('donna.evals.pairs_random'), $total);

        $moved = $candidates->sortByDesc(fn (array $pair): float => abs($pair['now']->judge_score - $pair['before']->judge_score))->take($total - $random);
        $others = $candidates->reject(fn (array $pair): bool => $moved->contains(fn (array $picked): bool => $picked['now']->is($pair['now'])))->shuffle()->take($random);

        foreach ($moved->concat($others) as ['now' => $now, 'before' => $before]) {
            $side = random_int(0, 1) === 0 ? 'a' : 'b';

            EvalPair::create([
                'eval_run_id' => $run->id,
                'eval_case_id' => $now->eval_case_id,
                'a_result_id' => $side === 'a' ? $now->id : $before->id,
                'b_result_id' => $side === 'a' ? $before->id : $now->id,
                'current_side' => $side,
            ]);
        }
    }

    /**
     * Each judged reply result of this run with the last judged result its case had before.
     *
     * @return Collection<int, array{now: EvalResult, before: EvalResult}>
     */
    private function candidates(EvalRun $run): Collection
    {
        return $run->results()
            ->where('status', EvalResultStatus::Complete)
            ->whereNotNull('judge_score')
            ->whereHas('case', fn ($query) => $query->where('kind', EvalKind::Reply))
            ->get()
            ->map(fn (EvalResult $now): ?array => ($before = EvalResult::query()
                ->where('eval_case_id', $now->eval_case_id)
                ->where('eval_run_id', '<', $run->id)
                ->where('status', EvalResultStatus::Complete)
                ->whereNotNull('judge_score')
                ->latest('eval_run_id')
                ->first()) === null ? null : ['now' => $now, 'before' => $before])
            ->filter()
            ->values();
    }
}
