<?php

namespace App\Jobs;

use App\Code\Tasks\Firing;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Starts the runs the queue has room and work for. Dispatched when a task
 * becomes startable or a repository comes free, and by the scheduler.
 */
class FireCodeRuns implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /** A fire is a POST to Anthropic; one retry covers a blip, and the scheduler covers the rest. */
    public int $tries = 2;

    public int $uniqueFor = 60;

    public function handle(Firing $firing): void
    {
        $firing->fire();
    }
}
