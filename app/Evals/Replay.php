<?php

namespace App\Evals;

use App\Models\Cost;

/**
 * What one replayed request came back with. The tool calls are what the
 * model asked for; none of them ran.
 */
final readonly class Replay
{
    /**
     * @param  list<array{name: string, input: mixed}>  $toolCalls
     */
    public function __construct(
        public string $model,
        public string $text,
        public array $toolCalls,
        public Cost $cost,
    ) {}

    /**
     * The text read as JSON, for a request that asked for structured output.
     *
     * @return array<string, mixed>|null
     */
    public function structured(): ?array
    {
        $decoded = json_decode($this->text, associative: true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @return array{text: string, tool_calls: list<array{name: string, input: mixed}>}
     */
    public function output(): array
    {
        return ['text' => $this->text, 'tool_calls' => $this->toolCalls];
    }
}
