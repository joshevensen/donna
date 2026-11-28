<?php

namespace Database\Factories;

use App\Enums\CommentKind;
use App\Models\Comment;
use App\Models\Issue;
use App\Models\PullRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Comment>
 */
class CommentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'commentable_type' => 'issue',
            'commentable_id' => Issue::factory(),
            'external_id' => (string) fake()->unique()->numberBetween(1_000, 9_999_999),
            'kind' => CommentKind::Conversation,
            'author' => 'joshevensen',
            'body' => fake()->sentence(),
            'posted_at' => now()->subDay(),
            'external_updated_at' => now()->subDay(),
        ];
    }

    /**
     * Written on the given issue or pull request.
     */
    public function on(Issue|PullRequest $subject): static
    {
        return $this->state(['commentable_type' => $subject->getMorphClass(), 'commentable_id' => $subject->getKey()]);
    }
}
