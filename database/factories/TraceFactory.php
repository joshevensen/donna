<?php

namespace Database\Factories;

use App\Enums\CostPurpose;
use App\Models\Trace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Trace>
 */
class TraceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purpose' => CostPurpose::Reply,
            'provider' => 'anthropic',
            'model' => 'claude-sonnet-5-5',
            'request' => ['messages' => [['role' => 'user', 'content' => 'Morning.']]],
            'response' => ['content' => [['type' => 'text', 'text' => 'Morning, Josh.']]],
        ];
    }
}
