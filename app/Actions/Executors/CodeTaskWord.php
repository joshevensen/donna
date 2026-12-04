<?php

namespace App\Actions\Executors;

use App\Actions\ActionFailed;
use App\Actions\Contracts\Executor;
use App\Code\Tasks\CodeTasks;
use App\Models\Action;
use App\Models\CodeTask;
use Illuminate\Support\Facades\DB;

/**
 * What Josh's word on a Code Task does: ready, go or stop. On his word in
 * the chat it runs at once; when the reply read outside text, his tap on
 * the card runs it. Either way the task is checked again just before, under
 * a lock: an approval never expires, and a run or the webhook may have
 * moved the task in the meantime.
 */
abstract class CodeTaskWord implements Executor
{
    public function __construct(protected CodeTasks $tasks) {}

    /**
     * Why it can't be done to this task now, or null when it can.
     */
    abstract protected function refusal(CodeTask $task): ?string;

    /**
     * Do it, under the task's lock. Returns what to keep as the result.
     *
     * @return array<string, mixed>
     */
    abstract protected function apply(CodeTask $task): array;

    public function stale(Action $action): ?string
    {
        $task = CodeTask::query()->with(['repository', 'specFile', 'pullRequest'])->find($action->payload['code_task_id']);

        return $task === null ? "Task {$action->payload['code_task_id']} no longer exists." : $this->refusal($task);
    }

    public function execute(Action $action): array
    {
        return DB::transaction(function () use ($action): array {
            $task = CodeTask::query()->with(['repository', 'specFile', 'pullRequest'])->lockForUpdate()->findOrFail($action->payload['code_task_id']);

            $refusal = $this->refusal($task);

            if ($refusal !== null) {
                throw new ActionFailed($refusal);
            }

            return $this->apply($task);
        });
    }

    public function unknown(): string
    {
        return 'Something went wrong partway. Ask what is in the queue to see where the task stands.';
    }
}
