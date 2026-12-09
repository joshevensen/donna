<?php

namespace App\Listeners;

use App\Catalog\Jobs\ProposeSwitches;
use App\Enums\Capability;
use App\Enums\EvalResultStatus;
use App\Evals\Events\EvalRunFinished;
use App\Models\AiModel;
use App\Models\AiModelCapability;
use App\Models\EvalResult;

/**
 * Copies a finished run's results onto the catalog: for each model and
 * kind it measured, the mean score of what completed and what a case cost
 * to replay, as "the latest, from run N". Then the switch rule looks at
 * them. A model or capability the catalog doesn't hold is left alone.
 */
class RecordCatalogScores
{
    public function handle(EvalRunFinished $event): void
    {
        $run = $event->run;
        $results = $run->results()->with('case:id,kind')->where('status', EvalResultStatus::Complete)->get();

        foreach ($run->kinds() as $kind) {
            foreach ($run->modelsFor($kind) as $modelId) {
                $mine = $results->filter(fn (EvalResult $result): bool => $result->case?->kind === $kind && $result->model === $modelId);
                $model = AiModel::query()->matching($modelId)->first();

                if ($mine->isEmpty() || $model === null) {
                    continue;
                }

                AiModelCapability::query()
                    ->where('ai_model_id', $model->id)
                    ->where('capability', Capability::from($kind->value))
                    // An older run finishing late never overwrites a newer score.
                    ->where(fn ($query) => $query->whereNull('eval_run_id')->orWhere('eval_run_id', '<', $run->id))
                    ->update([
                        'score' => round($mine->avg('score'), 4),
                        'cost_per_case_usd' => number_format($mine->avg(fn (EvalResult $result): float => (float) $result->usd), 6, '.', ''),
                        'eval_run_id' => $run->id,
                        'scored_at' => $run->finished_at ?? now(),
                        'updated_at' => now(),
                    ]);
            }
        }

        ProposeSwitches::dispatch($run);
    }
}
