<?php

namespace App\Code\Tasks;

use App\Enums\CodeTaskStatus;
use App\Models\CodeTask;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The queue of Code Tasks, worked out by code from their rows: never a
 * model call.
 *
 * - One task per repository. A repository is busy from the moment one of
 *   its tasks is claimed until that task is done or dropped, whatever it
 *   does meanwhile (blocked, review, revise, back to ready after a go).
 *   Only that task is handed out from it.
 * - `revise` before `ready`; a `ready` task only once everything it
 *   depends on is done; then by position.
 * - Up to `donna.code.runs` runs at once. A run that has started asks for
 *   its task with `next()`, so that counts tasks building; whether to start
 *   one also counts fires nothing has claimed yet (`runsGoing()`).
 */
class Queue
{
    /**
     * Every task a run could take now, in the order it should, ignoring the run limit.
     *
     * @return Collection<int, CodeTask>
     */
    public function eligible(): Collection
    {
        $busy = $this->startedByRepository();

        return CodeTask::query()
            ->whereIn('status', [CodeTaskStatus::Ready, CodeTaskStatus::Revise])
            ->whereHas('repository', fn (Builder $query) => $query->active())
            ->with(['repository', 'dependencies:id,status'])
            ->inQueueOrder()
            ->get()
            ->filter(fn (CodeTask $task): bool => $this->mayStart($task, $busy))
            ->sortBy(fn (CodeTask $task): array => [$task->status === CodeTaskStatus::Revise ? 0 : 1, $task->position, $task->id])
            ->values();
    }

    /**
     * The task a run that is asking should take, or null when there is none,
     * or as many are building as may.
     */
    public function next(): ?CodeTask
    {
        if ($this->building() >= config('donna.code.runs')) {
            return null;
        }

        return $this->eligible()->first();
    }

    /**
     * Whether a run may claim this task now.
     */
    public function canClaim(CodeTask $task): bool
    {
        return $this->building() < config('donna.code.runs')
            && $this->eligible()->contains(fn (CodeTask $eligible): bool => $eligible->is($task));
    }

    public function building(): int
    {
        return CodeTask::query()->where('status', CodeTaskStatus::Building)->count();
    }

    /**
     * Runs building now, plus runs fired lately that haven't claimed anything yet.
     */
    public function runsGoing(): int
    {
        return $this->building() + $this->firedAndUnclaimed()->count();
    }

    /**
     * Queued tasks a fire was sent for lately, which no run has claimed yet.
     *
     * @return Builder<CodeTask>
     */
    public function firedAndUnclaimed(): Builder
    {
        return CodeTask::query()
            ->whereIn('status', [CodeTaskStatus::Ready, CodeTaskStatus::Revise])
            ->where('fired_at', '>', now()->subMinutes(config('donna.code.unclaimed_minutes')));
    }

    /**
     * What a task still waits on before it can start: its dependencies that
     * aren't done, a dropped one included.
     *
     * @return Collection<int, CodeTask>
     */
    public function waitingOn(CodeTask $task): Collection
    {
        return $task->dependencies()->where('status', '!=', CodeTaskStatus::Done)->get();
    }

    /**
     * The task holding each busy repository, by repository ID.
     *
     * @return Collection<int, int>
     */
    private function startedByRepository(): Collection
    {
        return CodeTask::query()
            ->unfinished()
            ->whereNotNull('run_id')
            ->orderBy('claimed_at')
            ->pluck('id', 'repository_id');
    }

    /**
     * @param  Collection<int, int>  $busy
     */
    private function mayStart(CodeTask $task, Collection $busy): bool
    {
        $holder = $busy->get($task->repository_id);

        if ($holder !== null && $holder !== $task->id) {
            return false;
        }

        return $task->status === CodeTaskStatus::Revise
            || $task->dependencies->every(fn (CodeTask $dependency): bool => $dependency->status === CodeTaskStatus::Done);
    }
}
