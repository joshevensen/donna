<?php

namespace Tests\Fakes;

use App\Catalog\Contracts\ModelList;

/**
 * Anthropic's model list, answered with whatever a test gives it, each
 * model shaped as the Models API returns it.
 */
class FakeModelList implements ModelList
{
    /**
     * @param  list<array<string, mixed>>  $models
     */
    public function __construct(public array $models = []) {}

    public function all(): array
    {
        return $this->models;
    }

    /**
     * One model as the API lists it. `effort` is the effort levels it takes; empty for none.
     *
     * @param  list<string>  $effort
     * @return array<string, mixed>
     */
    public static function model(string $id, string $name, string $lifecycle = 'active', ?string $retiresAt = null, array $effort = ['low', 'medium', 'high', 'xhigh', 'max']): array
    {
        $level = fn (string $name): array => ['supported' => in_array($name, $effort, true)];

        return [
            'type' => 'model',
            'id' => $id,
            'display_name' => $name,
            'created_at' => '2026-12-01T00:00:00Z',
            'deprecated_at' => $lifecycle === 'active' ? null : '2026-12-08T00:00:00Z',
            'retires_at' => $retiresAt,
            'lifecycle' => $lifecycle,
            'line' => null,
            'max_input_tokens' => 1_000_000,
            'max_tokens' => 128_000,
            'capabilities' => [
                'batch' => ['supported' => true],
                'structured_outputs' => ['supported' => true],
                'effort' => ['supported' => $effort !== [], 'low' => $level('low'), 'medium' => $level('medium'), 'high' => $level('high'), 'xhigh' => $level('xhigh'), 'max' => $level('max')],
                'thinking' => ['supported' => true, 'types' => ['adaptive' => ['supported' => true], 'enabled' => ['supported' => false]]],
            ],
        ];
    }
}
