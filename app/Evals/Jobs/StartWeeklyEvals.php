<?php

namespace App\Evals\Jobs;

use App\Evals\EvalRuns;
use App\Models\EvalCase;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Starts the week's run on the models Donna uses now, when there is
 * anything in the set to replay.
 */
class StartWeeklyEvals implements ShouldQueue
{
    use Queueable;

    public function handle(EvalRuns $runs): void
    {
        if (EvalCase::query()->inTheSet()->exists()) {
            $runs->weekly();
        }
    }
}
