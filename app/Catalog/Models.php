<?php

namespace App\Catalog;

use App\Enums\Capability;
use App\Models\AiModel;
use App\Models\CapabilitySetting;

/**
 * Which model each capability runs on now, read from `capability_settings`.
 * Kept for one request or job (a scoped binding), so a reply's every step
 * uses the same model, and forgotten the moment a setting changes.
 */
class Models
{
    /**
     * @var array<string, CapabilitySetting>
     */
    private array $settings = [];

    public function for(Capability $capability): AiModel
    {
        return $this->setting($capability)->model;
    }

    public function setting(Capability $capability): CapabilitySetting
    {
        return $this->settings[$capability->value] ??= CapabilitySetting::query()
            ->where('capability', $capability)
            ->with('model.capabilities')
            ->firstOrFail();
    }

    /**
     * A setting changed: the next read sees it.
     */
    public function forget(): void
    {
        $this->settings = [];
    }
}
