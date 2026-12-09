<?php

namespace Database\Factories;

use App\Enums\Capability;
use App\Enums\CapabilityFit;
use App\Models\AiModel;
use App\Models\AiModelCapability;
use App\Models\EvalRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiModelCapability>
 */
class AiModelCapabilityFactory extends Factory
{
    /**
     * A model approved for tagging, not yet scored.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ai_model_id' => AiModel::factory(),
            'capability' => Capability::Tagging,
            'fit' => CapabilityFit::Approved,
            'reason' => 'Short structured answers suit it.',
        ];
    }

    public function proposed(): static
    {
        return $this->state(['fit' => CapabilityFit::Proposed]);
    }

    /**
     * Scored by a finished run, days ago.
     */
    public function scored(float $score, string $costPerCase = '0.010000', int $daysAgo = 1): static
    {
        return $this->state(fn (): array => [
            'score' => $score,
            'cost_per_case_usd' => $costPerCase,
            'eval_run_id' => EvalRun::factory(),
            'scored_at' => now()->subDays($daysAgo),
        ]);
    }
}
