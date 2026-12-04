<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Starts the runs the queue has room and work for.
 */
class FireCodeRuns implements ShouldQueue
{
    use Queueable;

    public function handle(): void {}
}
