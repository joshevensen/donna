<?php

namespace App\Actions\Executors;

use App\Models\CodeTask;

/**
 * Josh said go: a blocked task is queued again, and one in review is revised on the same PR.
 */
class GoOnCodeTask extends CodeTaskWord
{
    protected function refusal(CodeTask $task): ?string
    {
        return $this->tasks->whyNoGo($task);
    }

    protected function apply(CodeTask $task): array
    {
        return ['status' => $this->tasks->go($task)->value];
    }
}
