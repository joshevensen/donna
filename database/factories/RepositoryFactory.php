<?php

namespace Database\Factories;

use App\Models\Integration;
use App\Models\Repository;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Repository>
 */
class RepositoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->slug(2);

        return [
            'integration_id' => fn (): int => Integration::github()?->id ?? Integration::factory()->create()->id,
            'external_id' => (string) fake()->unique()->numberBetween(1_000, 9_999_999),
            'owner' => 'joshevensen',
            'name' => $name,
            'url' => "https://github.com/joshevensen/{$name}",
            'default_branch' => 'main',
            'private' => true,
            'pushed_at' => now()->subDay(),
            'synced_at' => now(),
        ];
    }

    /**
     * Named, with a matching address.
     */
    public function named(string $name, string $owner = 'joshevensen'): static
    {
        return $this->state(['owner' => $owner, 'name' => $name, 'url' => "https://github.com/{$owner}/{$name}"]);
    }

    public function archived(): static
    {
        return $this->state(['archived_at' => now()]);
    }

    public function removed(): static
    {
        return $this->state(['removed_at' => now()]);
    }
}
