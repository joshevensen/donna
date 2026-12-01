<?php

namespace Database\Factories;

use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Models\Action;
use App\Models\Repository;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Action>
 */
class ActionFactory extends Factory
{
    /**
     * A comment waiting for Josh's tap.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => ActionType::GitHubComment,
            'tier' => fn (array $attributes): string => ActionType::from($attributes['type'] instanceof ActionType ? $attributes['type']->value : $attributes['type'])->tier()->value,
            'status' => ActionStatus::Pending,
            'repository_id' => Repository::factory(),
            'summary' => 'Comment on fibermade-app #42',
            'payload' => ['number' => 42, 'kind' => 'issue', 'body' => fake()->sentence()],
            'payload_hash' => fn (array $attributes): string => hash('sha256', json_encode($attributes['payload'])),
            'proposed_at' => now(),
        ];
    }

    /**
     * Approved by Josh's tap exactly as first proposed, and done.
     */
    public function approved(): static
    {
        return $this->state(['status' => ActionStatus::Executed, 'decided_at' => now(), 'executed_at' => now()]);
    }

    public function declined(): static
    {
        return $this->state(['status' => ActionStatus::Declined, 'decided_at' => now()]);
    }

    public function of(ActionType $type): static
    {
        return $this->state(['type' => $type]);
    }
}
