<?php

namespace Database\Factories;

use App\Enums\EvalCaseStatus;
use App\Enums\EvalKind;
use App\Enums\EvalSignal;
use App\Enums\EvalVerdict;
use App\Models\EvalCase;
use App\Models\Message;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EvalCase>
 */
class EvalCaseFactory extends Factory
{
    /**
     * An active, good reply case that took one step.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => EvalKind::Reply,
            'status' => EvalCaseStatus::Active,
            'signal' => EvalSignal::Flagged,
            'verdict' => EvalVerdict::Good,
            'note' => null,
            'message_id' => Message::factory()->fromDonna(),
            'original_model' => 'claude-sonnet-5-5',
            'original_output' => ['text' => 'Sounds like a plan.', 'tool_calls' => []],
            'requests' => ['first' => self::request('Should I go to the meetup?')],
            'input_tokens' => 1000,
            'output_tokens' => 100,
            'replayable' => true,
        ];
    }

    /**
     * A request body as Donna sends it.
     *
     * @return array<string, mixed>
     */
    public static function request(string $said, string $model = 'claude-sonnet-5-5'): array
    {
        return [
            'model' => $model,
            'max_tokens' => 16000,
            'system' => [['type' => 'text', 'text' => 'You are Donna.', 'cache_control' => ['type' => 'ephemeral', 'ttl' => '1h']]],
            'messages' => [['role' => 'user', 'content' => $said]],
            'tools' => [['name' => 'remember', 'description' => 'Remember a fact.', 'input_schema' => ['type' => 'object', 'properties' => ['statement' => ['type' => 'string']]]]],
        ];
    }

    public function candidate(): static
    {
        return $this->state(['status' => EvalCaseStatus::Candidate, 'verdict' => null, 'signal' => EvalSignal::Rephrase]);
    }

    public function retired(): static
    {
        return $this->state(['status' => EvalCaseStatus::Retired]);
    }

    /**
     * A reply that called tools first, then answered.
     */
    public function twoSteps(): static
    {
        return $this->state(fn (): array => [
            'requests' => ['first' => self::request('What did I decide about the meetup?'), 'last' => self::request('What did I decide about the meetup? (with tool results)')],
            'original_output' => ['text' => 'You said you would skip it.', 'tool_calls' => [['name' => 'recall', 'input' => ['query' => 'meetup']]]],
        ]);
    }

    /**
     * A tagging case whose topics Josh accepted.
     *
     * @param  list<string>  $topics
     */
    public function tagging(array $topics = ['Fibermade']): static
    {
        return $this->state(fn (): array => [
            'kind' => EvalKind::Tagging,
            'signal' => EvalSignal::Sampled,
            'message_id' => Message::factory(),
            'original_model' => 'claude-haiku-5-5',
            'original_output' => ['topics' => $topics],
            'requests' => ['request' => [...self::request('Existing topics: …'), 'model' => 'claude-haiku-5-5']],
        ]);
    }

    /**
     * An extraction case: one fact from a day's request.
     */
    public function extraction(string $statement = 'Josh is moving to Austin.'): static
    {
        return $this->state(fn (): array => [
            'kind' => EvalKind::Extraction,
            'signal' => EvalSignal::ContradictedFact,
            'message_id' => null,
            'original_output' => ['statement' => $statement],
            'requests' => ['request' => self::request('The day: …')],
            'request_hash' => hash('sha256', 'day-2026-12-01'),
        ]);
    }

    public function notReplayable(): static
    {
        return $this->state(['requests' => null, 'replayable' => false, 'input_tokens' => 0, 'output_tokens' => 0]);
    }
}
