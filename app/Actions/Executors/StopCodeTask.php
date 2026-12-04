<?php

namespace App\Actions\Executors;

use App\Models\CodeTask;

/**
 * Josh said stop: the task leaves `building` and waits for his go.
 */
class StopCodeTask extends CodeTaskWord
{
    protected function refusal(CodeTask $task): ?string
    {
        return $this->tasks->whyNotStop($task);
    }

    protected function apply(CodeTask $task): array
    {
        $this->tasks->stop($task);

        return ['status' => $task->status->value];
    }
}
