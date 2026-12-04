<?php

namespace App\Code\Tasks;

use App\Enums\CodeTaskStatus;
use App\Models\CodeTask;
use Carbon\CarbonInterface;

/**
 * How a Code Task is put into words for Donna, by code. Titles are Josh's
 * and Donna's own; nothing here quotes what came from outside.
 */
class TaskText
{
    public function __construct(private Queue $queue) {}

    /**
     * "Task 42 "Shopify import" in fibermade-app (normal, ready, position 3)".
     */
    public function line(CodeTask $task): string
    {
        $flags = array_filter([
            $task->tier->value,
            $task->risk->value === 'normal' ? null : "risk: {$task->risk->value}",
            $task->status->value,
            $task->status->isFinished() ? null : "position {$task->position}",
        ]);

        return "{$task->label()} \"{$task->title}\" in {$task->repository->displayName()} (".implode(', ', $flags).')';
    }

    /**
     * What the task is doing or waiting on, in a sentence.
     */
    public function standing(CodeTask $task): string
    {
        $pullRequest = $task->pullRequest === null ? null : "PR #{$task->pullRequest->number} ({$task->pullRequest->url}, {$task->pullRequest->ci()->label()})";

        return match ($task->status) {
            CodeTaskStatus::Building => 'Building since '.$this->when($task->claimed_at).($task->session_url ? ", session {$task->session_url}" : '').($pullRequest ? ", {$pullRequest}" : ', no PR yet').'.',
            CodeTaskStatus::Blocked => match ($task->blocked_reason) {
                CodeTask::STOPPED => 'Stopped by Josh. It waits for his go.',
                CodeTask::PULL_REQUEST_CLOSED => 'Its PR was closed without merging. Josh decides: go builds it again, or he drops it.',
                default => 'The run asked a question and stopped (read it with code_task_read). It waits for Josh\'s answer and his go.',
            }.($pullRequest ? " {$pullRequest}." : ''),
            CodeTaskStatus::Review => "Ready for Josh's review: {$pullRequest}.",
            CodeTaskStatus::Revise => "Queued to be revised from Josh's review comments, on {$pullRequest}.",
            CodeTaskStatus::Done => 'Merged'.($pullRequest ? ": {$pullRequest}" : '').'.',
            default => '',
        };
    }

    /**
     * Why a queued task isn't next, or null when nothing holds it.
     */
    public function holdUp(CodeTask $task): ?string
    {
        if (! $task->repository->isActive()) {
            return "{$task->repository->displayName()} is archived or out of reach.";
        }

        $holder = CodeTask::query()->unfinished()->whereNotNull('run_id')
            ->where('repository_id', $task->repository_id)->whereKeyNot($task->id)->first();

        if ($holder !== null) {
            return "{$task->repository->displayName()} is busy with {$holder->label()} ({$holder->status->value}) until it is done or dropped.";
        }

        if ($task->status === CodeTaskStatus::Revise) {
            return null;
        }

        $waiting = $this->queue->waitingOn($task);

        if ($waiting->isEmpty()) {
            return null;
        }

        $dropped = $waiting->where('status', CodeTaskStatus::Dropped);

        return 'Waits on '.$waiting->map(fn (CodeTask $dependency): string => "{$dependency->label()} ({$dependency->status->value})")->implode(', ').'.'
            .($dropped->isEmpty() ? '' : ' '.$dropped->map->label()->implode(' and ').' '.($dropped->count() === 1 ? 'was' : 'were')
                .' dropped, so this never starts until Josh removes the dependency or drops this one too.');
    }

    private function when(?CarbonInterface $moment): string
    {
        return $moment === null ? 'just now' : $moment->copy()->timezone(config('donna.timezone'))->format('D M j g:i A');
    }
}
