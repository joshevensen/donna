<?php

namespace App\Http\Resources;

use App\Enums\Capability;
use App\Models\AiModel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One model in `/models`. Dates are days on Josh's clock; money is dollars as
 * text, as `/cost` has it. The display name comes from Anthropic's API.
 *
 * @mixin AiModel
 */
class AiModelResource extends JsonResource
{
    /**
     * @param  array<string, int>  $current  Which model each capability uses now.
     */
    public function __construct(AiModel $model, private array $current = [])
    {
        parent::__construct($model);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $timezone = config('donna.timezone');

        return [
            'model_id' => $this->model_id,
            'display_name' => $this->name(),
            'status' => $this->status->value,
            'retires_on' => $this->retires_at?->timezone($timezone)->toDateString(),
            'price' => $this->isPriced() ? [
                'input' => $this->input,
                'output' => $this->output,
                'cache_write' => $this->cache_write,
                'cache_write_1h' => $this->cache_write_1h,
                'cache_read' => $this->cache_read,
            ] : null,
            'capabilities' => collect(Capability::cases())->mapWithKeys(function (Capability $capability) use ($timezone): array {
                $row = $this->capability($capability);

                return [$capability->value => [
                    'fit' => $row?->fit->value,
                    'score' => $row?->score,
                    'cost_per_case_usd' => $row?->cost_per_case_usd,
                    'scored_on' => $row?->scored_at?->timezone($timezone)->toDateString(),
                    'in_use' => ($this->current[$capability->value] ?? null) === $this->id,
                ]];
            })->all(),
        ];
    }
}
