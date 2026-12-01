<?php

namespace Database\Factories;

use App\Enums\ActionType;
use App\Enums\TrustGrantState;
use App\Models\Repository;
use App\Models\TrustGrant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TrustGrant>
 */
class TrustGrantFactory extends Factory
{
    /**
     * Trust Josh has granted for comments in one repo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'action_type' => ActionType::GitHubComment,
            'repository_id' => Repository::factory(),
            'state' => TrustGrantState::Granted,
            'granted_at' => now(),
        ];
    }

    public function of(ActionType $type): static
    {
        return $this->state(['action_type' => $type]);
    }
}
