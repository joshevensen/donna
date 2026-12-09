<?php

namespace App\Catalog;

use App\Catalog\Contracts\ModelList;
use App\Catalog\Jobs\ProposeCapabilities;
use App\Enums\AiModelStatus;
use App\Enums\CapabilityFit;
use App\Models\AiModel;
use Carbon\CarbonImmutable;

/**
 * Brings the catalog in line with Anthropic's list, once a day. A model it
 * hasn't seen becomes a `proposed` row and gets a proposal of where it could
 * be tried; a known model's lifecycle follows Anthropic's, and a model Donna
 * uses that is being retired is news for Josh. Nothing here changes what
 * Donna runs on. All of it is code; no model is asked anything.
 */
class Sync
{
    public function __construct(private ModelList $list, private Leaving $leaving) {}

    /**
     * @return array{new: int, changed: int}
     */
    public function run(): array
    {
        $counts = ['new' => 0, 'changed' => 0];

        foreach ($this->list->all() as $listed) {
            $model = $this->known((string) $listed['id']);
            $status = AiModelStatus::tryFrom((string) ($listed['lifecycle'] ?? 'active')) ?? AiModelStatus::Active;

            $facts = array_filter([
                'display_name' => $listed['display_name'] ?? null,
                'api_capabilities' => $listed['capabilities'] ?? null,
            ], fn (mixed $value): bool => $value !== null) + [
                'retires_at' => isset($listed['retires_at']) ? CarbonImmutable::parse($listed['retires_at']) : null,
            ];

            if ($model === null) {
                // A model on its way out was never Donna's to try: only a new, active one is news.
                if ($status !== AiModelStatus::Active) {
                    continue;
                }

                $model = AiModel::create([...$facts, 'provider' => 'anthropic', 'model_id' => $listed['id'], 'status' => AiModelStatus::Proposed, 'first_seen_at' => now()]);

                ProposeCapabilities::dispatch($model);
                $counts['new']++;

                continue;
            }

            $was = $model->status;
            $model->update([...$facts, 'status' => $this->status($model, $status)]);

            if ($model->status !== $was) {
                $counts['changed']++;

                if ($model->status->isLeaving()) {
                    $this->leaving->tell($model);
                }
            }
        }

        return $counts;
    }

    /**
     * The row for a listed ID: its own, or the undated row of a dated ID.
     */
    private function known(string $id): ?AiModel
    {
        return AiModel::query()->matching($id)->first();
    }

    /**
     * Anthropic decides whether a model is leaving; Josh decides whether an active one is past `proposed`.
     */
    private function status(AiModel $model, AiModelStatus $lifecycle): AiModelStatus
    {
        if ($lifecycle->isLeaving()) {
            return $lifecycle;
        }

        if (! $model->status->isLeaving()) {
            return $model->status;
        }

        return $model->capabilities()->where('fit', CapabilityFit::Approved)->exists() ? AiModelStatus::Active : AiModelStatus::Proposed;
    }
}
