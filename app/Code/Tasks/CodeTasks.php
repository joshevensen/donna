<?php

namespace App\Code\Tasks;

use App\Actions\Actions;
use App\Actions\Change;
use App\Enums\ActionType;
use App\Enums\CodeTaskNoteKind;
use App\Enums\CodeTaskStatus;
use App\Enums\CodeTaskTier;
use App\Jobs\FireCodeRuns;
use App\Models\CodeTask;
use App\Models\CodeTaskNote;
use Illuminate\Support\Facades\DB;

/**
 * The one place a Code Task's status changes. Josh's word (ready, go, stop)
 * comes through the action service's executors; the run's reports through
 * the plugins' API; what happens on GitHub through the webhook. Every change is
 * logged as an action, and anything that may free a slot or a repository
 * asks for runs to be started.
 */
class CodeTasks
{
    public function __construct(private Actions $actions, private Queue $queue) {}

    /**
     * Why Josh's "ready" can't be done, in plain words, or null when it can.
     */
    public function whyNotReady(CodeTask $task): ?string
    {
        $spec = $task->specFile?->trashed() ? null : $task->specFile?->body();
        $questions = Spec::openQuestions($spec);

        return match (true) {
            $task->status === CodeTaskStatus::Blocked => "{$task->label()} is blocked, not a draft: when the question is settled, Josh says go.",
            ! in_array($task->status, [CodeTaskStatus::Idea, CodeTaskStatus::Draft], true) => "{$task->label()} is already {$task->status->value}; only an idea or a draft is marked ready.",
            $task->tier === CodeTaskTier::Exploratory => "{$task->label()} is exploratory, and an exploratory task is never queued: it needs a prototype first. Change its tier when Josh knows what he wants.",
            blank($spec) => "{$task->label()} has no spec yet. Write one first, even a sentence or two for a trivial task.",
            $questions !== [] => "{$task->label()} can't be ready while its spec has open questions (".count($questions).'): '
                .implode('; ', array_map(fn (string $question): string => mb_strimwidth($question, 0, 160, '…'), array_slice($questions, 0, 5)))
                .'. Settle them with Josh and take them out of the spec first.',
            ! $task->repository->isActive() => "{$task->repository->displayName()} is archived or out of reach, so nothing can be built there.",
            default => null,
        };
    }

    /**
     * Why Josh's "go" can't be done, or null when it can.
     */
    public function whyNoGo(CodeTask $task): ?string
    {
        return match ($task->status) {
            CodeTaskStatus::Blocked => null,
            CodeTaskStatus::Review => $task->pullRequest?->isOpen() ? null : "{$task->label()}'s pull request isn't open, so there is nothing to revise.",
            CodeTaskStatus::Ready, CodeTaskStatus::Revise, CodeTaskStatus::Building => "{$task->label()} is already {$task->status->value}: nothing waits on a go.",
            default => "{$task->label()} is {$task->status->value}. Go is for a task that is blocked, or in review with Josh's comments to act on; a draft is marked ready instead.",
        };
    }

    /**
     * Why Josh's "stop" can't be done, or null when it can.
     */
    public function whyNotStop(CodeTask $task): ?string
    {
        return $task->status === CodeTaskStatus::Building ? null : "{$task->label()} is {$task->status->value}, not building, so there is no run to stop.";
    }

    /**
     * Josh said ready: the spec locks and the task joins the queue.
     */
    public function markReady(CodeTask $task): void
    {
        $this->move($task, CodeTaskStatus::Ready, 'marked ready by Josh', ['fired_at' => null, 'fires' => 0], log: false);
    }

    /**
     * Josh said go: back in the queue, to be revised on the same PR when it
     * has an open one, or built afresh when it hasn't.
     */
    public function go(CodeTask $task): CodeTaskStatus
    {
        $revise = $task->pullRequest?->isOpen() ?? false;
        $to = $revise ? CodeTaskStatus::Revise : CodeTaskStatus::Ready;

        $this->move($task, $to, 'go from Josh', [
            'blocked_reason' => null,
            'question' => null,
            'fired_at' => null,
            'fires' => 0,
            // A closed PR is finished with: the next run opens a new one.
            ...($revise ? [] : ['pull_request_id' => null, 'pull_request_number' => null]),
        ], log: false);

        return $to;
    }

    /**
     * Josh said stop: the task leaves `building`, and the run that held it
     * is refused from its next call on.
     */
    public function stop(CodeTask $task): void
    {
        $this->move($task, CodeTaskStatus::Blocked, 'stopped by Josh', ['blocked_reason' => CodeTask::STOPPED, 'question' => null], log: false);
    }

    /**
     * Change a task's status and log it. Saved under the caller's lock.
     *
     * @param  array<string, mixed>  $attributes  Anything else that changes with it.
     * @param  bool  $log  False when the action that caused it is already the log's row (Josh's word).
     */
    public function move(CodeTask $task, CodeTaskStatus $to, string $why, array $attributes = [], bool $log = true): void
    {
        $from = $task->status;

        DB::transaction(function () use ($task, $to, $why, $attributes, $log, $from): void {
            $task->update([...$attributes, 'status' => $to, 'status_changed_at' => $from === $to ? $task->status_changed_at : now()]);

            if ($log && $from !== $to) {
                $this->actions->record(ActionType::CodeTaskStatus, new Change(
                    message: '',
                    summary: "{$task->label()} ({$task->title}): {$from->value} → {$to->value}, {$why}",
                    payload: ['code_task_id' => $task->id, 'from' => $from->value, 'to' => $to->value],
                    repository: $task->repository,
                ));
            }
        });

        if (in_array($to, [CodeTaskStatus::Ready, CodeTaskStatus::Revise, CodeTaskStatus::Done, CodeTaskStatus::Dropped], true)) {
            $this->queueChanged();
        }
    }

    /**
     * Something Josh should hear about in Donna's next reply. Written by
     * code, never quoting what came from outside.
     */
    public function note(?CodeTask $task, CodeTaskNoteKind $kind, string $body): CodeTaskNote
    {
        return CodeTaskNote::create(['code_task_id' => $task?->id, 'kind' => $kind, 'body' => $body, 'created_at' => now()]);
    }

    /**
     * A task may have become startable, or a run may have ended: start what can be started.
     */
    public function queueChanged(): void
    {
        FireCodeRuns::dispatch()->afterCommit();
    }

    /**
     * Put a task at a place in the queue (1 is first) and renumber the rest.
     */
    public function place(CodeTask $task, int $position): void
    {
        DB::transaction(function () use ($task, $position): void {
            DB::select('select pg_advisory_xact_lock(?)', [crc32('donna:code-task-positions')]);

            $order = CodeTask::query()->unfinished()->whereKeyNot($task->id)->inQueueOrder()->pluck('id')->all();

            array_splice($order, max(0, min($position - 1, count($order))), 0, [$task->id]);

            foreach ($order as $index => $id) {
                CodeTask::query()->whereKey($id)->where('position', '!=', $index + 1)->update(['position' => $index + 1]);
            }

            $task->position = array_search($task->id, $order, true) + 1;
        });
    }

    /**
     * The position a new task takes: last.
     */
    public function lastPosition(): int
    {
        return ((int) CodeTask::query()->max('position')) + 1;
    }

    public function queue(): Queue
    {
        return $this->queue;
    }
}
