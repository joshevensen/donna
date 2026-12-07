<?php

namespace App\Evals;

use App\Costs\Pricing;
use App\Enums\EvalKind;
use App\Models\EvalCase;
use Illuminate\Support\Collection;

/**
 * What a run should cost, worked out by code before it starts: each case's
 * token counts from when it was frozen, priced for each model it will be
 * replayed on, plus the judge. Cases from the same day's extraction share
 * one replay and one judgment, so they are counted once.
 */
class Estimate
{
    /**
     * Rough tokens of one judgment: the exchange, the standard and the new answer in; a score and a reason out.
     */
    private const int JUDGE_INPUT_TOKENS = 2500;

    private const int JUDGE_OUTPUT_TOKENS = 300;

    public function __construct(private Pricing $pricing) {}

    /**
     * @param  Collection<int, EvalCase>  $cases
     * @param  array<string, list<string>>  $models  Models per kind.
     * @return numeric-string
     */
    public function usd(Collection $cases, array $models): string
    {
        $total = 0.0;

        foreach ($models as $kind => $kindModels) {
            $replays = $this->replays($cases->where('kind', EvalKind::from($kind)));

            foreach ($kindModels as $model) {
                foreach ($replays as $case) {
                    $total += (float) $this->pricing->price($model, $case->input_tokens, $case->output_tokens);
                }

                if ($kind !== EvalKind::Tagging->value) {
                    $total += $replays->count() * (float) $this->pricing->price(
                        config('donna.evals.judge.model'), self::JUDGE_INPUT_TOKENS, self::JUDGE_OUTPUT_TOKENS,
                    );
                }
            }
        }

        return number_format($total, 6, '.', '');
    }

    /**
     * One case per replay: extraction cases of the same day are one request.
     *
     * @param  Collection<int, EvalCase>  $cases
     * @return Collection<int, EvalCase>
     */
    private function replays(Collection $cases): Collection
    {
        return $cases->unique(fn (EvalCase $case): string => $case->request_hash ?? "case:{$case->id}")->values();
    }
}
