<?php

namespace Database\Factories;

use App\Enums\AiModelStatus;
use App\Enums\Capability;
use App\Enums\CapabilityFit;
use App\Models\AiModel;
use App\Models\AiModelCapability;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiModel>
 */
class AiModelFactory extends Factory
{
    /**
     * An active, priced Anthropic model Josh already knows about.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $version = fake()->unique()->numberBetween(10, 999);

        return [
            'provider' => 'anthropic',
            'model_id' => "claude-test-{$version}",
            'display_name' => "Claude Test {$version}",
            'status' => AiModelStatus::Active,
            'input' => 1.00,
            'cache_write' => 1.25,
            'cache_write_1h' => 2.00,
            'cache_read' => 0.10,
            'output' => 5.00,
            'priced_at' => now()->subMonth(),
            'first_seen_at' => now()->subMonth(),
            'new_noted_at' => now()->subMonth(),
        ];
    }

    /**
     * Just found by the sync: no price, and Josh not told yet.
     */
    public function proposed(): static
    {
        return $this->unpriced()->state(['status' => AiModelStatus::Proposed, 'new_noted_at' => null, 'first_seen_at' => now()]);
    }

    public function unpriced(): static
    {
        return $this->state(['input' => null, 'cache_write' => null, 'cache_write_1h' => null, 'cache_read' => null, 'output' => null, 'priced_at' => null]);
    }

    public function deprecated(): static
    {
        return $this->state(['status' => AiModelStatus::Deprecated]);
    }

    /**
     * Priced per million tokens: input and output, the cache rates from the usual multiples.
     */
    public function priced(float $input, float $output): static
    {
        return $this->state([
            'input' => $input,
            'cache_write' => $input * 1.25,
            'cache_write_1h' => $input * 2,
            'cache_read' => $input * 0.1,
            'output' => $output,
            'priced_at' => now()->subMonth(),
        ]);
    }

    /**
     * Approved for these capabilities (all of them when none are named).
     */
    public function approvedFor(Capability ...$capabilities): static
    {
        return $this->afterCreating(function (AiModel $model) use ($capabilities): void {
            foreach ($capabilities ?: Capability::cases() as $capability) {
                AiModelCapability::factory()->for($model, 'model')->create(['capability' => $capability, 'fit' => CapabilityFit::Approved]);
            }
        });
    }
}
