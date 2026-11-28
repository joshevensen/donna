<?php

namespace Database\Factories;

use App\Enums\CheckStatus;
use App\Models\Check;
use App\Models\PullRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Check>
 */
class CheckFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pull_request_id' => PullRequest::factory(),
            'external_id' => 'run:'.fake()->unique()->numberBetween(1_000, 9_999_999),
            'sha' => fn (array $attributes): string => PullRequest::find($attributes['pull_request_id'])->head_sha,
            'name' => 'Tests',
            'status' => CheckStatus::Completed,
            'conclusion' => 'success',
            'started_at' => now()->subMinutes(5),
            'completed_at' => now()->subMinutes(3),
        ];
    }

    public function failed(): static
    {
        return $this->state(['status' => CheckStatus::Completed, 'conclusion' => 'failure']);
    }

    public function running(): static
    {
        return $this->state(['status' => CheckStatus::InProgress, 'conclusion' => null, 'completed_at' => null]);
    }
}
