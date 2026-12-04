<?php

namespace App\Code\Tasks;

use App\Enums\CodeTaskStatus;
use App\Files\EditRefused;
use App\Models\CodeTask;
use App\Models\File;

/**
 * A spec doesn't change under a run. Asked before every new version of a
 * File, whoever writes it (Donna's edit, a revert, Josh in the viewer):
 *
 * - an idea, a draft or a blocked task's spec can be edited (an answer to
 *   the run's question can go in; the next run reads it fresh);
 * - editing a ready task's spec moves it back to draft, so Josh says ready again;
 * - while a run holds the task, or once it is done or dropped, the edit is refused.
 */
class SpecLock
{
    public function __construct(private CodeTasks $tasks) {}

    /**
     * Called inside the transaction that writes the version, so the task's status can't change in between.
     *
     * @throws EditRefused
     */
    public function beforeWrite(File $file): void
    {
        $task = CodeTask::query()->where('spec_file_id', $file->id)->with('repository')->lockForUpdate()->first();

        if ($task === null) {
            return;
        }

        match (true) {
            $task->status === CodeTaskStatus::Idea => $this->tasks->move($task, CodeTaskStatus::Draft, 'its spec was started'),
            $task->status->specIsOpen() => null,
            $task->status === CodeTaskStatus::Ready => $this->tasks->move($task, CodeTaskStatus::Draft, 'its spec was edited, so it waits for Josh to say ready again'),
            $task->status->isFinished() => throw new EditRefused("{$file->name} is the spec of {$task->label()}, which is {$task->status->value}: it stays as it was built from. Nothing was changed."),
            default => throw new EditRefused("{$file->name} is the spec of {$task->label()}, and a run holds it ({$task->status->value}), so it is locked. Nothing was changed. "
                .'Josh stops it first, or comments on the pull request instead.'),
        };
    }
}
