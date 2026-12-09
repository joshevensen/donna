<?php

namespace App\Catalog;

use App\Enums\AiModelStatus;
use App\Enums\Capability;
use App\Enums\CapabilityFit;
use App\Models\AiModel;
use App\Models\AiModelCapability;
use App\Models\CapabilitySetting;
use Illuminate\Database\Eloquent\Collection;

/**
 * The catalog as Josh reads it, in `/models`, the `models` tool and the
 * proposal's prompt: each model's status, price and, per capability, its
 * place and latest score. A query and formatting, no model.
 */
class Catalog
{
    /**
     * Statuses in the order they are listed.
     */
    private const array ORDER = [AiModelStatus::Active, AiModelStatus::Proposed, AiModelStatus::Deprecated, AiModelStatus::Retired];

    /**
     * Every model, by status, cheapest first within a status (unpriced last).
     *
     * @return Collection<int, AiModel>
     */
    public function models(): Collection
    {
        return AiModel::query()->with('capabilities')->get()
            ->sortBy([
                fn (AiModel $a, AiModel $b): int => array_search($a->status, self::ORDER, true) <=> array_search($b->status, self::ORDER, true),
                fn (AiModel $a, AiModel $b): int => self::listPrice($a) <=> self::listPrice($b),
                fn (AiModel $a, AiModel $b): int => $a->model_id <=> $b->model_id,
            ])
            ->values();
    }

    /**
     * Which model each capability uses now, by capability.
     *
     * @return array<string, int>
     */
    public function current(): array
    {
        return CapabilitySetting::query()->pluck('ai_model_id', 'capability')->all();
    }

    /**
     * The settings, in the enum's order.
     *
     * @return Collection<int, CapabilitySetting>
     */
    public function settings(): Collection
    {
        return CapabilitySetting::query()->with('model')->get()
            ->sortBy(fn (CapabilitySetting $setting): int|false => array_search($setting->capability, Capability::cases(), true))
            ->values();
    }

    /**
     * The whole catalog as text, one model a line, after each capability's setting.
     */
    public function text(): string
    {
        $current = $this->current();

        return $this->settings()->map(fn (CapabilitySetting $setting): string => sprintf(
            '%s uses %s (margin %s, floor %s).',
            ucfirst($setting->capability->value),
            $setting->model->name(),
            self::number($setting->margin),
            self::number($setting->floor),
        ))->implode("\n")
            ."\n\n".$this->models()->map(fn (AiModel $model): string => '- '.$this->line($model, $current))->implode("\n");
    }

    /**
     * @param  array<string, int>  $current
     */
    public function line(AiModel $model, array $current): string
    {
        $status = $model->status->value.($model->retires_at === null ? '' : ', retires '.$model->retires_at->timezone(config('donna.timezone'))->format('M j, Y'));

        $places = collect(Capability::cases())->map(function (Capability $capability) use ($model, $current): string {
            $row = $model->capability($capability);
            $inUse = ($current[$capability->value] ?? null) === $model->id ? ' (in use)' : '';

            return "{$capability->value}: ".$this->place($row).$inUse;
        })->implode('; ');

        return "{$model->name()} ({$model->model_id}): {$status}; ".self::price($model)."; {$places}";
    }

    private function place(?AiModelCapability $row): string
    {
        return match (true) {
            $row === null => 'not proposed',
            $row->fit === CapabilityFit::Rejected => 'rejected',
            $row->fit === CapabilityFit::Proposed => 'proposed'.($row->recommended === null ? '' : ($row->recommended ? ', worth trying' : ', not worth trying')),
            $row->score === null => 'approved, not scored',
            default => sprintf('%s on %s, $%s a case', self::number($row->score), $row->scored_at->timezone(config('donna.timezone'))->format('M j'), self::number((float) $row->cost_per_case_usd, 4)),
        };
    }

    /**
     * Input and output per million tokens, or that there is none.
     */
    public static function price(AiModel $model): string
    {
        return $model->isPriced()
            ? sprintf('$%s in, $%s out per million tokens', self::number((float) $model->input), self::number((float) $model->output))
            : 'no price yet';
    }

    /**
     * A number without trailing zeros past two places: 0.05, 0.125, 2.00.
     */
    public static function number(float $value, int $places = 6): string
    {
        $text = rtrim(rtrim(number_format($value, $places, '.', ''), '0'), '.');

        return str_contains($text, '.') && strlen(substr($text, strpos($text, '.') + 1)) >= 2 ? $text : number_format($value, 2, '.', '');
    }

    /**
     * What sorts a model by price: a million tokens in and out. Unpriced models sort last.
     */
    private static function listPrice(AiModel $model): float
    {
        return $model->isPriced() ? (float) $model->input + (float) $model->output : PHP_FLOAT_MAX;
    }
}
