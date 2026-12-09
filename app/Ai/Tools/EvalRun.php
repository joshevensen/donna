<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Ai\Contracts\EvalTool;
use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Enums\Capability;
use App\Enums\EvalKind;
use App\Evals\Estimate;
use App\Evals\EvalRuns;
use App\Models\AiModel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class EvalRun implements EvalTool, Tool
{
    public function __construct(private Actions $actions, private EvalRuns $runs, private Estimate $estimate) {}

    public static function changes(): array
    {
        return [ActionType::EvalRun];
    }

    public function name(): string
    {
        return 'eval_run';
    }

    public function description(): string
    {
        return 'Propose a comparison run: the eval set replayed on the models Josh names, for the kinds of work he names. It costs real money, so it always waits for his tap on a card that shows the estimate.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate([
            'models' => ['required', 'array', 'min:1', 'max:4'],
            'models.*' => ['string', 'distinct'],
            'kinds' => ['required', 'array', 'min:1'],
            'kinds.*' => ['distinct', Rule::enum(EvalKind::class)],
        ]);

        // Only a model in the catalog, priced and approved for the kind of work, is evaluated on it.
        $chosen = [];

        foreach ($input['models'] as $name) {
            $model = AiModel::named($name);

            if ($model === null) {
                return "{$name} isn't in the model catalog. Nothing was proposed.";
            }

            foreach ($input['kinds'] as $kind) {
                $refusal = $model->whyNotFor(Capability::from($kind));

                if ($refusal !== null) {
                    return "{$refusal} Nothing was proposed.";
                }
            }

            $chosen[] = $model->model_id;
        }

        $input['models'] = array_values(array_unique($chosen));
        $models = collect($input['kinds'])->mapWithKeys(fn (string $kind): array => [$kind => $input['models']])->all();
        $cases = $this->runs->cases($models);

        if ($cases->isEmpty()) {
            return 'There are no cases of those kinds in the eval set yet, so there is nothing to run.';
        }

        $usd = $this->estimate->usd($cases, $models);

        $action = $this->actions->propose(
            ActionType::EvalRun,
            sprintf('Run evals: %s on %s (%d cases), about $%s', implode(', ', $input['kinds']), implode(' and ', $input['models']), $cases->count(), number_format((float) $usd, 2)),
            ['models' => $models, 'cases' => $cases->count(), 'estimated_usd' => $usd],
        );

        if (is_string($action)) {
            return $action;
        }

        return $action->status === ActionStatus::Pending
            ? "Proposed (action #{$action->id}). It waits for Josh's tap on the card, which shows the estimate. Nothing runs or is spent until then."
            : "Not started: {$action->error}";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'models' => $schema->array()->items($schema->string())->description('The models to compare, by id (claude-haiku-5-5) or name (Haiku 5.5). Each must be priced and approved for every kind named.')->required(),
            'kinds' => $schema->array()->items($schema->string()->enum(array_map(fn (EvalKind $kind): string => $kind->value, EvalKind::cases())))->description('Which kinds of work to replay.')->required(),
        ];
    }
}
