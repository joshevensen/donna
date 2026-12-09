<?php

namespace App\Evals\Events;

use App\Models\EvalRun;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A run finished and its report is posted. The catalog takes its scores from here.
 */
class EvalRunFinished
{
    use Dispatchable;

    public function __construct(public EvalRun $run) {}
}
