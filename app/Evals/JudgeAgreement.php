<?php

namespace App\Evals;

use App\Models\EvalPair;

/**
 * How often the judge's scores pick the same side Josh picked blind, over
 * his last `judge_picks` picks. Below `judge_floor` the judge is shown as
 * untrusted; with fewer than `judge_min_picks`, as not yet checked.
 */
class JudgeAgreement
{
    /**
     * @return array{picks: int, agreed: int, share: float|null, trusted: bool|null}
     */
    public function figure(): array
    {
        $picks = EvalPair::query()
            ->chosen()
            ->with(['a', 'b'])
            ->latest('chosen_at')
            ->latest('id')
            ->limit(config('donna.evals.judge_picks'))
            ->get()
            ->filter(fn (EvalPair $pair): bool => $pair->judgesChoice() !== null);

        $agreed = $picks->filter(fn (EvalPair $pair): bool => $pair->choice === $pair->judgesChoice())->count();

        if ($picks->count() < config('donna.evals.judge_min_picks')) {
            return ['picks' => $picks->count(), 'agreed' => $agreed, 'share' => null, 'trusted' => null];
        }

        $share = $agreed / $picks->count();

        return ['picks' => $picks->count(), 'agreed' => $agreed, 'share' => $share, 'trusted' => $share >= config('donna.evals.judge_floor')];
    }
}
