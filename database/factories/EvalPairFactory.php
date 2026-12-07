<?php

namespace Database\Factories;

use App\Models\EvalCase;
use App\Models\EvalPair;
use App\Models\EvalResult;
use App\Models\EvalRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EvalPair>
 */
class EvalPairFactory extends Factory
{
    /**
     * A waiting pair, this run's output on side B.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'eval_run_id' => EvalRun::factory(),
            'eval_case_id' => EvalCase::factory(),
            'a_result_id' => fn (array $attributes): int => EvalResult::factory()->create(['eval_case_id' => $attributes['eval_case_id']])->id,
            'b_result_id' => fn (array $attributes): int => EvalResult::factory()->create(['eval_case_id' => $attributes['eval_case_id'], 'eval_run_id' => $attributes['eval_run_id']])->id,
            'current_side' => 'b',
            'choice' => null,
        ];
    }
}
