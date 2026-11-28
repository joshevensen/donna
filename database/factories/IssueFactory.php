<?php

namespace Database\Factories;

use App\Enums\IssueState;
use App\Models\Issue;
use App\Models\Repository;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Issue>
 */
class IssueFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'repository_id' => Repository::factory(),
            'external_id' => (string) fake()->unique()->numberBetween(1_000, 9_999_999),
            'number' => fake()->unique()->numberBetween(1, 100_000),
            'title' => fake()->sentence(4),
            'body' => fake()->paragraph(),
            'state' => IssueState::Open,
            'author' => 'joshevensen',
            'assignees' => [],
            'labels' => [],
            'url' => fn (array $attributes): string => Repository::find($attributes['repository_id'])->url."/issues/{$attributes['number']}",
            'opened_at' => now()->subDays(2),
            'external_updated_at' => now()->subDay(),
        ];
    }

    public function closed(): static
    {
        return $this->state(['state' => IssueState::Closed, 'closed_at' => now()]);
    }

    public function removed(): static
    {
        return $this->state(['removed_at' => now()]);
    }
}
