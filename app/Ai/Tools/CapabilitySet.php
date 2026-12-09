<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Actions\Change;
use App\Ai\Contracts\Classified;
use App\Catalog\Catalog;
use App\Catalog\Models;
use App\Enums\ActionType;
use App\Enums\Capability;
use App\Models\CapabilitySetting;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Josh's margin and floor for a capability: how much lower a cheaper model
 * may score and still be proposed, and the score below which a model is
 * never proposed (and the current one is replaced). A change inside Donna,
 * logged as it happens.
 */
class CapabilitySet implements Classified, Tool
{
    public function __construct(private Actions $actions, private Models $models) {}

    public static function changes(): array
    {
        return [ActionType::CapabilitySet];
    }

    public function name(): string
    {
        return 'capability_set';
    }

    public function description(): string
    {
        return 'Set a capability\'s margin (how much lower, on the 0 to 1 eval score, a cheaper model may score and still be proposed) '
            .'and floor (the score below which a model is never proposed), only as Josh says. Give either or both.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate([
            'capability' => ['required', Rule::enum(Capability::class)],
            'margin' => ['nullable', 'numeric', 'between:0,1', 'required_without:floor'],
            'floor' => ['nullable', 'numeric', 'between:0,1'],
        ]);

        $capability = Capability::from($input['capability']);
        $setting = CapabilitySetting::query()->where('capability', $capability)->sole();
        $changes = array_filter([
            'margin' => isset($input['margin']) ? round((float) $input['margin'], 4) : null,
            'floor' => isset($input['floor']) ? round((float) $input['floor'], 4) : null,
        ], fn (?float $value, string $key): bool => $value !== null && $value !== $setting->{$key}, ARRAY_FILTER_USE_BOTH);

        if ($changes === []) {
            return ucfirst($capability->value).' already has that margin and floor.';
        }

        $said = collect($changes)->map(fn (float $value, string $key): string => "{$key} ".Catalog::number($value))->implode(' and ');

        return $this->actions->once(ActionType::CapabilitySet, ['capability_set', $capability->value, $changes], function () use ($setting, $capability, $changes, $said): Change {
            $before = collect($changes)->map(fn (float $value, string $key): float => $setting->{$key})->all();

            $setting->update($changes);
            $this->models->forget();

            return new Change(
                message: ucfirst($capability->value)." now has {$said}. The next eval run's scores are weighed with it.",
                summary: ucfirst($capability->value).": {$said}",
                payload: ['capability' => $capability->value, ...$changes, 'before' => $before],
            );
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'capability' => $schema->string()->enum(Capability::class)->required(),
            'margin' => $schema->number()->min(0)->max(1)->description('0.05 means a model may score up to 0.05 lower.'),
            'floor' => $schema->number()->min(0)->max(1)->description('0.5 means no model scoring under 0.5 is proposed.'),
        ];
    }
}
