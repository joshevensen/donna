<?php

namespace Database\Factories;

use App\Enums\Capability;
use App\Models\AiModel;
use App\Models\CapabilitySetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CapabilitySetting>
 */
class CapabilitySettingFactory extends Factory
{
    /**
     * Tagging on its own model, with the seeded margin and floor.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'capability' => Capability::Tagging,
            'ai_model_id' => AiModel::factory(),
            'margin' => 0.05,
            'floor' => 0.5,
        ];
    }
}
