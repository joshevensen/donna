<?php

namespace App\Evals;

use App\Enums\EvalKind;
use App\Enums\EvalRunKind;
use App\Enums\EvalRunStatus;
use App\Evals\Jobs\RunEvals;
use App\Models\Action;
use App\Models\EvalCase;
use App\Models\EvalRun;
use Illuminate\Database\Eloquent\Collection;

/**
 * Starts a run of the set: the weekly one on the models Donna uses now, or
 * a comparison Josh approved. The cases are fixed when it starts, so one
 * added or retired during the run doesn't change what it measured.
 */
class EvalRuns
{
    public function __construct(private Estimate $estimate) {}

    public function weekly(): EvalRun
    {
        return $this->start(
            EvalRunKind::Weekly,
            collect(EvalKind::cases())->mapWithKeys(fn (EvalKind $kind): array => [$kind->value => [$kind->currentModel()]])->all(),
        );
    }

    /**
     * @param  array<string, list<string>>  $models  Models per kind.
     */
    public function start(EvalRunKind $kind, array $models, ?Action $action = null): EvalRun
    {
        $cases = $this->cases($models);

        $run = EvalRun::create([
            'kind' => $kind,
            'status' => EvalRunStatus::Running,
            'models' => $models,
            'judge' => config('donna.evals.judge.model'),
            'case_ids' => $cases->modelKeys(),
            'estimated_usd' => $this->estimate->usd($cases, $models),
            'action_id' => $action?->id,
            'started_at' => now(),
        ]);

        RunEvals::dispatch($run);

        return $run;
    }

    /**
     * The cases a run on these kinds would replay.
     *
     * @param  array<string, list<string>>  $models
     * @return Collection<int, EvalCase>
     */
    public function cases(array $models): Collection
    {
        return EvalCase::query()->inTheSet()->whereIn('kind', array_keys($models))->orderBy('id')->get();
    }
}
