<?php

namespace App\Actions\Executors;

use App\Models\CodeTask;

/**
 * Josh said ready: the spec locks and the task joins the queue.
 */
class MarkCodeTaskReady extends CodeTaskWord
{
    protected function refusal(CodeTask $task): ?string
    {
        return $this->tasks->whyNotReady($task);
    }

    protected function apply(CodeTask $task): array
    {
        $this->tasks->markReady($task);

        return ['status' => $task->status->value];
    }
}
