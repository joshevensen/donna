<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Ai\Contracts\Classified;
use App\Ai\Tools\Concerns\ProposesActions;
use App\Catalog\Catalog;
use App\Catalog\Warnings;
use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Enums\Capability;
use App\Models\AiModel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Josh's word on which model a capability uses. Like his other words on how
 * Donna works, it runs at once, and waits for his tap when the reply read
 * text from outside; it is never offered for trust. A model without a
 * price, not approved there, or retired is refused before anything is
 * proposed, and again by the executor just before it runs.
 */
class ModelSet implements Classified, Tool
{
    use ProposesActions;

    public function __construct(private Actions $actions, private Catalog $catalog) {}

    public static function changes(): array
    {
        return [ActionType::ModelSet];
    }

    public function name(): string
    {
        return 'model_set';
    }

    public function description(): string
    {
        return 'Set which model a capability (reply, tagging or extraction) uses, only when Josh has said so himself ("use Sonnet 5.5 for tagging"). '
            .'Never on your own initiative: switches you would suggest come from the eval scores, on a card. Only the model changes.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate([
            'model' => ['required', 'string', 'max:100'],
            'capability' => ['required', Rule::enum(Capability::class)],
        ]);

        $model = AiModel::named($input['model']);
        $capability = Capability::from($input['capability']);

        if ($model === null) {
            return "{$input['model']} isn't in the model catalog. Nothing was changed.";
        }

        $from = AiModel::query()->find($this->catalog->current()[$capability->value]);

        if ($from?->is($model)) {
            return "{$capability->value} already uses {$model->name()}.";
        }

        $refusal = $model->whyNotFor($capability);

        if ($refusal !== null) {
            return "{$refusal} Nothing was changed.";
        }

        $warnings = Warnings::for($model, $capability);

        $outcome = $this->actions->propose(
            ActionType::ModelSet,
            ucfirst($capability->value).": use {$model->name()}".($from === null ? '' : " instead of {$from->name()}"),
            [
                'capability' => $capability->value,
                'ai_model_id' => $model->id,
                'model_id' => $model->model_id,
                'from_ai_model_id' => $from?->id,
                'from_model_id' => $from?->model_id,
                // The scores at the time, for the history.
                'scores' => ['from' => $from?->capability($capability)?->score, 'to' => $model->capability($capability)?->score],
                'card' => implode("\n", [
                    ucfirst($capability->value).': '.($from === null ? '' : "{$from->name()} → ")."{$model->name()}, on Josh's word.",
                    ...$warnings,
                    'Only the model changes; effort, token limits and caching stay as they are.',
                ]),
            ],
        );

        if (is_string($outcome) || $outcome->status !== ActionStatus::Executed) {
            return $this->said($outcome);
        }

        return ucfirst($capability->value)." now uses {$model->name()}, from the next one."
            .($warnings === [] ? '' : ' Tell Josh: '.implode(' ', $warnings));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'model' => $schema->string()->description('The model, by id (claude-sonnet-5-5) or name (Sonnet 5.5).')->required(),
            'capability' => $schema->string()->enum(Capability::class)->required(),
        ];
    }
}
