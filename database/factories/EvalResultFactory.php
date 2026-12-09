<?php

namespace Database\Factories;

use App\Enums\EvalResultStatus;
use App\Models\EvalCase;
use App\Models\EvalResult;
use App\Models\EvalRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EvalResult>
 */
class EvalResultFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'eval_run_id' => EvalRun::factory(),
            'eval_case_id' => EvalCase::factory(),
            'model' => 'claude-sonnet-5-5',
            'status' => EvalResultStatus::Complete,
            'output' => ['text' => fake()->sentence()],
            'tool_calls' => [],
            'checks' => [],
            'score' => 0.75,
            'judge_score' => 0.75,
            'judge_reason' => 'Close to what Josh wanted.',
            'usd' => '0.01',
        ];
    }

    public function scored(float $score): static
    {
        return $this->state(['score' => $score, 'judge_score' => $score]);
    }

    public function failed(): static
    {
        return $this->state(['status' => EvalResultStatus::Failed, 'score' => null, 'judge_score' => null, 'error' => 'Overloaded.']);
    }
}
