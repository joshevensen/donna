<?php

namespace Database\Factories;

use App\Models\Integration;
use App\Models\WebhookDelivery;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WebhookDelivery>
 */
class WebhookDeliveryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'integration_id' => Integration::factory(),
            'external_id' => (string) fake()->uuid(),
            'event' => 'ping',
            'payload' => [],
            'created_at' => now(),
        ];
    }
}
