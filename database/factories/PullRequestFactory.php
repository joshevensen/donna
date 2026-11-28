<?php

namespace Database\Factories;

use App\Enums\PullRequestState;
use App\Models\PullRequest;
use App\Models\Repository;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PullRequest>
 */
class PullRequestFactory extends Factory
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
            'state' => PullRequestState::Open,
            'draft' => false,
            'author' => 'joshevensen',
            'head_branch' => 'claude/'.fake()->slug(2),
            'head_sha' => fake()->sha1(),
            'base_branch' => 'main',
            'assignees' => [],
            'url' => fn (array $attributes): string => Repository::find($attributes['repository_id'])->url."/pull/{$attributes['number']}",
            'opened_at' => now()->subDays(2),
            'external_updated_at' => now()->subDay(),
        ];
    }

    public function merged(): static
    {
        return $this->state(['state' => PullRequestState::Merged, 'closed_at' => now(), 'merged_at' => now()]);
    }

    public function closed(): static
    {
        return $this->state(['state' => PullRequestState::Closed, 'closed_at' => now()]);
    }
}
