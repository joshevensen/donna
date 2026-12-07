<?php

namespace Database\Factories;

use App\Enums\EvalRunKind;
use App\Enums\EvalRunStatus;
use App\Models\EvalRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EvalRun>
 */
class EvalRunFactory extends Factory
{
    /**
     * A finished weekly run of replies on Sonnet.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => EvalRunKind::Weekly,
            'status' => EvalRunStatus::Complete,
            'models' => ['reply' => ['claude-sonnet-5-5']],
            'judge' => 'claude-opus-5-5',
            'usd' => '0.10',
            'started_at' => now()->subHour(),
            'finished_at' => now()->subMinutes(50),
        ];
    }

    public function running(): static
    {
        return $this->state(['status' => EvalRunStatus::Running, 'finished_at' => null]);
    }
}
