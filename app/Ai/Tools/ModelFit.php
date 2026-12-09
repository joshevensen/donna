<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Actions\Change;
use App\Ai\Contracts\Classified;
use App\Catalog\Catalog;
use App\Catalog\Offers;
use App\Enums\ActionType;
use App\Enums\AiModelStatus;
use App\Enums\Capability;
use App\Enums\CapabilityFit;
use App\Models\AiModel;
use App\Models\AiModelCapability;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Josh's decision on where a model may be tried. Approved, it can be
 * evaluated there and (once priced) chosen; rejected, it never is, and is
 * never proposed there again. A proposal changes nothing until he decides.
 */
class ModelFit implements Classified, Tool
{
    public function __construct(private Actions $actions, private Offers $offers) {}

    public static function changes(): array
    {
        return [ActionType::ModelFit];
    }

    public function name(): string
    {
        return 'model_fit';
    }

    public function description(): string
    {
        return 'Approve or reject a model for one capability (reply, tagging or extraction), only as Josh decides it. '
            .'Approved, it can be evaluated there and, once priced, chosen; rejected, it never is. Call once per capability he decided.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate([
            'model' => ['required', 'string', 'max:100'],
            'capability' => ['required', Rule::enum(Capability::class)],
            'decision' => ['required', Rule::in(['approve', 'reject'])],
        ]);

        $model = AiModel::named($input['model']);
        $capability = Capability::from($input['capability']);
        $fit = $input['decision'] === 'approve' ? CapabilityFit::Approved : CapabilityFit::Rejected;

        if ($model === null) {
            return "{$input['model']} isn't in the model catalog. Nothing was changed.";
        }

        if ($fit === CapabilityFit::Rejected && app(Catalog::class)->current()[$capability->value] === $model->id) {
            return "{$model->name()} is what {$capability->value} uses now, so it can't be rejected there. Set another model for {$capability->value} first. Nothing was changed.";
        }

        if ($model->capability($capability)?->fit === $fit) {
            return "{$model->name()} is already {$fit->value} for {$capability->value}.";
        }

        $said = $this->actions->once(ActionType::ModelFit, ['model_fit', $model->id, $capability->value, $fit->value], function () use ($model, $capability, $fit): Change {
            AiModelCapability::query()->updateOrCreate(['ai_model_id' => $model->id, 'capability' => $capability], ['fit' => $fit]);

            // Approved somewhere, a model Josh has only been told about is now one he uses.
            if ($fit === CapabilityFit::Approved && $model->status === AiModelStatus::Proposed) {
                $model->update(['status' => AiModelStatus::Active]);
            }

            return new Change(
                message: "{$model->name()} is {$fit->value} for {$capability->value}.".($fit === CapabilityFit::Approved && ! $model->isPriced() ? ' It has no price yet: ask Josh for it, since it can\'t be used or evaluated without one.' : ''),
                summary: ucfirst($fit->value)." {$model->name()} for {$capability->value}",
                payload: ['ai_model_id' => $model->id, 'model_id' => $model->model_id, 'capability' => $capability->value, 'fit' => $fit->value],
            );
        });

        $offer = $fit === CapabilityFit::Approved ? $this->offers->forNewModel($model->refresh()) : null;

        return $offer === null ? $said : "{$said}\n\n{$offer}";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'model' => $schema->string()->description('The model, by id (claude-haiku-5-5) or name (Haiku 5.5).')->required(),
            'capability' => $schema->string()->enum(Capability::class)->required(),
            'decision' => $schema->string()->enum(['approve', 'reject'])->required(),
        ];
    }
}
