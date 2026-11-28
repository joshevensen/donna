<?php

namespace App\Listeners;

use App\Traces\TraceRecorder;
use Laravel\Ai\Events\StepFailed;

/**
 * A step that threw is still a model call worth seeing: what was sent and
 * what the provider said back.
 */
class RecordFailedStep
{
    public function __construct(private TraceRecorder $traces) {}

    public function handle(StepFailed $event): void
    {
        $this->traces->failedStep($event);
    }
}
