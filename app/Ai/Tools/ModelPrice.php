<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Actions\Change;
use App\Ai\Contracts\Classified;
use App\Catalog\Catalog;
use App\Catalog\Offers;
use App\Enums\ActionType;
use App\Models\AiModel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Saves the price Josh gives for a model. Costs already recorded keep what
 * they were billed at; only calls from now on use the new price. Until a
 * model has one, it is never used or evaluated.
 */
class ModelPrice implements Classified, Tool
{
    public function __construct(private Actions $actions, private Offers $offers) {}

    public static function changes(): array
    {
        return [ActionType::ModelPrice];
    }

    public function name(): string
    {
        return 'model_price';
    }

    public function description(): string
    {
        return 'Save a model\'s price, only as Josh gives it ("Haiku 5.5 is $0.10 in, $0.50 out"): US dollars per million tokens. '
            .'Input and output are needed; if he left one out, ask him. Cache rates are optional and default from the input rate (writes 1.25x, one-hour writes 2x, reads 0.1x). '
            .'Never guess or look up a price yourself.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate([
            'model' => ['required', 'string', 'max:100'],
            'input' => ['required', 'numeric', 'min:0', 'max:1000'],
            'output' => ['required', 'numeric', 'min:0', 'max:1000'],
            'cache_write' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'cache_write_1h' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'cache_read' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ]);

        $model = AiModel::named($input['model']);

        if ($model === null) {
            return "{$input['model']} isn't in the model catalog. Nothing was saved.";
        }

        $rates = ['input' => (float) $input['input'], 'output' => (float) $input['output']];

        foreach (AiModel::CACHE_MULTIPLIERS as $field => $multiple) {
            $rates[$field] = isset($input[$field]) ? (float) $input[$field] : round($rates['input'] * $multiple, 6);
        }

        $firstPrice = ! $model->isPriced();

        $said = $this->actions->once(ActionType::ModelPrice, ['model_price', $model->id, $rates], function () use ($model, $rates): Change {
            $before = $model->isPriced() ? Catalog::price($model) : null;

            $model->update([...$rates, 'priced_at' => now()]);

            return new Change(
                message: "Saved: {$model->name()} is ".Catalog::price($model).sprintf(' (cache writes $%s, one-hour writes $%s, reads $%s).', ...array_map(Catalog::number(...), [$rates['cache_write'], $rates['cache_write_1h'], $rates['cache_read']]))
                    .' Costs already recorded keep what they were billed at.',
                summary: "Priced {$model->name()}: ".Catalog::price($model).($before === null ? '' : " (was {$before})"),
                payload: ['ai_model_id' => $model->id, 'model_id' => $model->model_id, ...$rates, 'before' => $before],
            );
        });

        // Its first price may be what makes a new model ready to try; a changed price isn't news to the evals.
        $offer = $firstPrice ? $this->offers->forNewModel($model->refresh()) : null;

        return $offer === null ? $said : "{$said}\n\n{$offer}";
    }

    public function schema(JsonSchema $schema): array
    {
        $rate = fn (string $what) => $schema->number()->description("USD per million tokens: {$what}.");

        return [
            'model' => $schema->string()->description('The model, by id (claude-haiku-5-5) or name (Haiku 5.5).')->required(),
            'input' => $rate('input')->required(),
            'output' => $rate('output')->required(),
            'cache_write' => $rate('five-minute cache writes, only if Josh gave it'),
            'cache_write_1h' => $rate('one-hour cache writes, only if Josh gave it'),
            'cache_read' => $rate('cache reads, only if Josh gave it'),
        ];
    }
}
