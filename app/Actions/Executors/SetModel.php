<?php

namespace App\Actions\Executors;

use App\Actions\Contracts\Executor;
use App\Catalog\Models;
use App\Enums\Capability;
use App\Models\Action;
use App\Models\AiModel;
use App\Models\CapabilitySetting;

/**
 * A capability's model changes: on Josh's word, or on his tap on a switch
 * Donna suggested. The next reply, tag or extraction uses it; nothing in
 * flight is interrupted, since each reads the setting when it starts.
 */
class SetModel implements Executor
{
    public function __construct(private Models $models) {}

    public function stale(Action $action): ?string
    {
        $capability = Capability::from($action->payload['capability']);
        $model = AiModel::query()->with('capabilities')->find($action->payload['ai_model_id']);

        if ($model === null) {
            return 'That model is no longer in the catalog.';
        }

        $refusal = $model->whyNotFor($capability);

        if ($refusal !== null) {
            return $refusal;
        }

        $current = CapabilitySetting::query()->where('capability', $capability)->value('ai_model_id');

        // A suggestion was worked out against the model in use then; if that has changed, its numbers are about something else.
        return ($action->payload['suggested'] ?? false) && $current !== $action->payload['from_ai_model_id']
            ? ucfirst($capability->value).' has changed model since this was suggested, so its comparison no longer holds.'
            : null;
    }

    public function execute(Action $action): array
    {
        $capability = Capability::from($action->payload['capability']);

        CapabilitySetting::query()->where('capability', $capability)->update(['ai_model_id' => $action->payload['ai_model_id'], 'updated_at' => now()]);

        $this->models->forget();

        return ['capability' => $capability->value, 'model_id' => $action->payload['model_id']];
    }

    public function unknown(): string
    {
        return 'It is not known whether the model was changed. Type /models to see what each job uses now.';
    }
}
