<?php

namespace App\Actions\Executors;

use App\Actions\Contracts\Executor;
use App\Enums\EvalRunKind;
use App\Evals\EvalRuns;
use App\Models\Action;

/**
 * Josh tapped Approve on a comparison: the run starts, on the models and
 * kinds the card showed, over the cases in the set at that moment.
 */
class StartEvalRun implements Executor
{
    public function __construct(private EvalRuns $runs) {}

    public function stale(Action $action): ?string
    {
        return $this->runs->cases($action->payload['models'])->isEmpty()
            ? 'There are no cases of those kinds in the eval set any more.'
            : null;
    }

    public function execute(Action $action): array
    {
        $run = $this->runs->start(EvalRunKind::OnDemand, $action->payload['models'], $action);

        return ['eval_run_id' => $run->id];
    }

    public function unknown(): string
    {
        return 'Something went wrong while starting the run; it may or may not have started. Ask me how the last run did before starting another.';
    }
}
