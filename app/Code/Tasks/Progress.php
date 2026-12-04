<?php

namespace App\Code\Tasks;

use App\Code\Source\WorkingCopy;
use App\Enums\CiResult;
use App\Enums\CodeTaskNoteKind;
use App\Enums\CodeTaskStatus;
use App\Models\CodeTask;
use Illuminate\Support\Facades\DB;

/**
 * Whether a building task's pull request has reached review: ready (not a
 * draft) and CI green, whichever arrives last. Checked again on every PR
 * and check event, and when the run reports it finished, since the PR is
 * often marked ready before CI is done. A repository with no workflow
 * files in its working copy has no CI, and counts as green once the PR is
 * ready.
 *
 * A revision runs on a PR that is already ready, so for a revision the PR
 * only counts once the run has pushed since its claim or reported that it
 * finished.
 */
class Progress
{
    public function __construct(private CodeTasks $tasks) {}

    public function check(CodeTask $task): void
    {
        DB::transaction(function () use ($task): void {
            $task = CodeTask::query()->with(['repository', 'pullRequest.checks'])->lockForUpdate()->find($task->id);

            if ($task === null || $task->status !== CodeTaskStatus::Building || ! $this->isReadyForReview($task)) {
                return;
            }

            $pullRequest = $task->pullRequest;

            $this->tasks->move($task, CodeTaskStatus::Review, "PR #{$pullRequest->number} is ready and {$pullRequest->ci()->label()}");

            $results = $task->files()->where('kind', 'result')->count();

            $this->tasks->note($task, CodeTaskNoteKind::Review, "{$task->label()} \"{$task->title}\" in {$task->repository->displayName()} is ready for Josh's review: "
                ."PR #{$pullRequest->number}, {$pullRequest->url} ({$pullRequest->ci()->label()}). Tell him, with the link."
                .($results > 0 ? " The run sent {$results} screenshot".($results === 1 ? '' : 's').' of what it built: read the task with code_task_read to show them beside the mockup.' : ''));
        });
    }

    private function isReadyForReview(CodeTask $task): bool
    {
        $pullRequest = $task->pullRequest;

        if ($pullRequest === null || ! $pullRequest->isOpen() || $pullRequest->draft) {
            return false;
        }

        // A revision starts on a PR that is already ready: it counts once the run has done something since.
        $sinceClaim = $task->claimed_head_sha === null
            || $pullRequest->head_sha !== $task->claimed_head_sha
            || ($task->reported_ready_at !== null && $task->claimed_at !== null && $task->reported_ready_at->gte($task->claimed_at));

        if (! $sinceClaim) {
            return false;
        }

        return match ($pullRequest->ci()) {
            CiResult::Passing => true,
            CiResult::None => WorkingCopy::hasCi($task->repository) === false,
            default => false,
        };
    }
}
