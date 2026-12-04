<?php

namespace App\Ai\Tools\Concerns;

use App\Models\CodeTask;

/**
 * For tools that act on one Code Task by its number.
 */
trait FindsCodeTasks
{
    private function codeTask(int $id): CodeTask|string
    {
        return CodeTask::query()->with(['repository', 'specFile', 'pullRequest.checks', 'dependencies'])->find($id)
            ?? "There is no Task {$id}. code_tasks lists the queue.";
    }
}
