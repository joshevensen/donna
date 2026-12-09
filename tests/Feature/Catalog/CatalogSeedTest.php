<?php

use App\Enums\AiModelStatus;
use App\Enums\Capability;
use App\Enums\CapabilityFit;
use App\Models\AiModel;
use App\Models\CapabilitySetting;

// Story 6: a deploy changes nothing. The settings are the models config chose, at the prices it held.
it('seeds the settings from the old config models and the prices from the old pricing table', function (): void {
    $settings = CapabilitySetting::query()->with('model')->get()->mapWithKeys(fn (CapabilitySetting $setting): array => [$setting->capability->value => $setting->model->model_id]);

    expect($settings->all())->toEqual(['reply' => 'claude-sonnet-5-5', 'tagging' => 'claude-haiku-5-5', 'extraction' => 'claude-sonnet-5-5'])
        ->and(CapabilitySetting::query()->pluck('margin')->unique()->all())->toBe([0.05])
        ->and(AiModel::query()->orderBy('model_id')->get()->mapWithKeys(fn (AiModel $model): array => [$model->model_id => [
            (float) $model->input, (float) $model->cache_write, (float) $model->cache_write_1h, (float) $model->cache_read, (float) $model->output,
        ]])->all())->toEqual([
            'claude-haiku-5-5' => [0.10, 0.125, 0.20, 0.01, 0.50],
            'claude-opus-5-5' => [4.00, 5.00, 8.00, 0.20, 20.00],
            'claude-sonnet-5' => [2.00, 2.50, 4.00, 0.20, 10.00],
            'claude-sonnet-5-5' => [2.00, 2.50, 4.00, 0.10, 10.00],
        ])
        ->and(AiModel::query()->where('model_id', 'claude-haiku-5-5')->sole()->long_context)->toMatchArray(['threshold' => 100_000, 'input' => 0.5, 'output' => 2.5])
        ->and(AiModel::query()->where('status', '!=', AiModelStatus::Active)->exists())->toBeFalse()
        // Every seeded model can still be compared on any kind of work, as before the catalog.
        ->and(AiModel::query()->with('capabilities')->get()->every(fn (AiModel $model): bool => collect(Capability::cases())
            ->every(fn (Capability $capability): bool => $model->capability($capability)?->fit === CapabilityFit::Approved)))->toBeTrue();
});

it('keeps a model the server chose with its old variable', function (): void {
    $migration = require database_path('migrations/2026_12_09_023104_create_model_catalog_tables.php');
    $migration->down();

    $_ENV['DONNA_TAGGING_MODEL'] = 'claude-sonnet-5';

    try {
        $migration->up();
    } finally {
        unset($_ENV['DONNA_TAGGING_MODEL']);
    }

    expect(Capability::Tagging->model()->model_id)->toBe('claude-sonnet-5');
});
