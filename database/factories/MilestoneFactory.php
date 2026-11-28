<?php

namespace Database\Factories;

use App\Enums\MilestoneState;
use App\Models\Milestone;
use App\Models\Repository;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Milestone>
 */
class MilestoneFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $number = fake()->unique()->numberBetween(1, 100_000);

        return [
            'repository_id' => Repository::factory(),
            'external_id' => (string) fake()->unique()->numberBetween(1_000, 9_999_999),
            'number' => $number,
            'title' => fake()->words(2, true),
            'state' => MilestoneState::Open,
            'external_updated_at' => now(),
        ];
    }
}
