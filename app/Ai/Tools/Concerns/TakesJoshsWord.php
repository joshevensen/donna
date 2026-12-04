<?php

namespace App\Ai\Tools\Concerns;

use App\Actions\Actions;
use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Models\Action;
use App\Models\CodeTask;
use Laravel\Ai\Tools\Request;

/**
 * For the tools that carry Josh's word on a Code Task: ready, go, stop.
 * They are permanent-tier Action Types: on his word in the chat they run at
 * once, and when the reply read text from outside (GitHub, the web, the
 * code, a run's question or note) they wait for his tap on a card. They are
 * never offered for trust. What may be done is checked by code before
 * anything is proposed, and again by the executor just before it runs.
 */
trait TakesJoshsWord
{
    use FindsCodeTasks;

    abstract protected function type(): ActionType;

    /**
     * Why it can't be done now, or null when it can.
     */
    abstract protected function refusal(CodeTask $task): ?string;

    /**
     * The card's one line.
     */
    abstract protected function summary(CodeTask $task): string;

    /**
     * What to tell the model once it is done.
     */
    abstract protected function done(CodeTask $task, Action $action): string;

    public function handle(Request $request): string
    {
        $input = $request->validate(['task' => ['required', 'integer']]);

        $task = $this->codeTask($input['task']);

        if (is_string($task)) {
            return $task;
        }

        $refusal = $this->refusal($task);

        if ($refusal !== null) {
            return $refusal.' Nothing was done.';
        }

        $action = resolve(Actions::class)->propose(
            $this->type(),
            $this->summary($task),
            ['code_task_id' => $task->id, 'title' => $task->title],
            $task->repository,
        );

        if (is_string($action)) {
            return $action;
        }

        return match ($action->status) {
            ActionStatus::Executed => $this->done($task->refresh(), $action),
            ActionStatus::Failed => "Not done: {$action->error}",
            ActionStatus::Declined => "Josh declined this (action #{$action->id}). Don't propose it again unless he asks.",
            default => "Not done yet (action #{$action->id}). Text from outside (GitHub, the web, the code, or what a run sent) was read in this reply, "
                ."so this waits for Josh's tap on a card under your reply. Tell him you are asking him to confirm it there. Nothing has changed.",
        };
    }
}
