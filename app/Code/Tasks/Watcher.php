<?php

namespace App\Code\Tasks;

use App\Enums\CiResult;
use App\Enums\CodeTaskNoteKind;
use App\Enums\CodeTaskStatus;
use App\Enums\PullRequestState;
use App\Integrations\GitHub\Orc;
use App\Integrations\GitHub\RunMarker;
use App\Models\Check;
use App\Models\CodeTask;
use App\Models\Comment;
use App\Models\PullRequest;
use Illuminate\Support\Facades\DB;

/**
 * Watching a Code Task's pull request (phase-6.md, Watching the PR). Called
 * whenever Donna's copy of a pull request, one of its comments or one of
 * its checks changes, by a webhook or the hourly catch-up alike, so a
 * missed delivery is caught up too. It reads her synced rows, never a
 * payload.
 *
 * - The PR is linked to its task by the `donna:task` marker, only when
 *   `RunMarker::wrote()` agrees, and only in the task's own repository.
 * - Merged: done. Closed without merging: blocked, for Josh to decide.
 * - Ready and CI green, whichever comes last: review (`Progress`).
 * - A `donna:question` comment: blocked, with one push (`Runs::block`).
 * - While it waits in review: Josh's comments and CI turning red are noted
 *   for him; nothing moves until his go.
 */
class Watcher
{
    public function __construct(private CodeTasks $tasks, private Runs $runs, private Progress $progress) {}

    public function pullRequestSaved(PullRequest $pullRequest): void
    {
        if (! $pullRequest->wasRecentlyCreated && ! $pullRequest->wasChanged()) {
            return;
        }

        $task = $this->link($pullRequest) ?? $this->taskOn($pullRequest);

        if ($task === null) {
            return;
        }

        match ($pullRequest->state) {
            PullRequestState::Merged => $this->merged($task, $pullRequest),
            PullRequestState::Closed => $this->closed($task, $pullRequest),
            PullRequestState::Open => $this->changed($task),
        };
    }

    public function commentSaved(Comment $comment): void
    {
        if (! $comment->wasRecentlyCreated || $comment->removed_at !== null || ! $comment->commentable instanceof PullRequest) {
            return;
        }

        $task = $this->taskOn($comment->commentable);

        if ($task === null) {
            return;
        }

        $byRun = RunMarker::wrote($comment->body, $comment->author);

        if ($byRun && RunMarker::kind($comment->body) === RunMarker::QUESTION) {
            $this->runs->block($task, RunMarker::withoutMarker($comment->body));

            return;
        }

        if ($byRun && $task->status === CodeTaskStatus::Building) {
            $this->runs->active($task);

            return;
        }

        // Josh's own words on a PR waiting for him. Anyone else's are ignored: on a public repo anyone can comment.
        if (! $byRun && $task->status === CodeTaskStatus::Review && $this->isJosh($comment->author)) {
            $this->tasks->note($task, CodeTaskNoteKind::Commented, "Josh commented on PR #{$comment->commentable->number} of {$task->label()} \"{$task->title}\" while it waits for his review ({$comment->url}). "
                .'Nothing happens until he says go; then the run revises the same PR from his comments.');
        }
    }

    public function checkSaved(Check $check): void
    {
        $pullRequest = $check->pullRequest;

        // Only the checks on the PR's latest commit count.
        if ($pullRequest === null || $check->sha !== $pullRequest->head_sha) {
            return;
        }

        $task = $this->taskOn($pullRequest);

        if ($task === null) {
            return;
        }

        if ($task->status === CodeTaskStatus::Review && $pullRequest->ci() === CiResult::Failing) {
            $this->ciTurnedRed($task, $pullRequest);

            return;
        }

        $this->changed($task);
    }

    /**
     * Link a PR to the task its marker names, or that its run reported.
     * Only a task a run has started, in the same repository, and not one
     * already linked to another open PR.
     */
    private function link(PullRequest $pullRequest): ?CodeTask
    {
        $byMarker = RunMarker::wrote($pullRequest->body, $pullRequest->author) ? RunMarker::taskId($pullRequest->body) : null;

        $task = CodeTask::query()
            ->unfinished()
            ->whereNotNull('run_id')
            ->where('repository_id', $pullRequest->repository_id)
            ->where(fn ($query) => $query->whereKey($byMarker ?? 0)->orWhere('pull_request_number', $pullRequest->number))
            ->with(['pullRequest', 'repository'])
            ->first();

        if ($task === null || $task->pull_request_id === $pullRequest->id) {
            return $task;
        }

        if ($task->pullRequest?->isOpen() && $task->pull_request_id !== $pullRequest->id) {
            return null;
        }

        $task->update(['pull_request_id' => $pullRequest->id, 'pull_request_number' => $pullRequest->number, 'last_activity_at' => now()]);

        return $task->setRelation('pullRequest', $pullRequest);
    }

    private function taskOn(PullRequest $pullRequest): ?CodeTask
    {
        return CodeTask::query()->unfinished()->where('pull_request_id', $pullRequest->id)->with('repository')->first();
    }

    /**
     * Josh merged it: done, the repository is free, and what waited on it may start.
     */
    private function merged(CodeTask $task, PullRequest $pullRequest): void
    {
        $moved = DB::transaction(function () use ($task, $pullRequest): bool {
            $task = CodeTask::query()->lockForUpdate()->find($task->id);

            if ($task === null || $task->status->isFinished()) {
                return false;
            }

            $this->tasks->move($task, CodeTaskStatus::Done, "PR #{$pullRequest->number} merged");

            return true;
        });

        if ($moved) {
            $this->tasks->note($task, CodeTaskNoteKind::Done, "{$task->label()} \"{$task->title}\" is done: Josh merged PR #{$pullRequest->number}. "
                .'Its repository is free, and whatever waited on it can start.');
        }
    }

    /**
     * Closed without merging: blocked for Josh to decide. The repository
     * stays busy until he says go (a fresh run, a new PR) or drops it.
     */
    private function closed(CodeTask $task, PullRequest $pullRequest): void
    {
        $moved = DB::transaction(function () use ($task, $pullRequest): bool {
            $task = CodeTask::query()->lockForUpdate()->find($task->id);

            if ($task === null || ! $task->status->isHeldByARun()) {
                return false;
            }

            $this->tasks->move($task, CodeTaskStatus::Blocked, "PR #{$pullRequest->number} closed without merging", ['blocked_reason' => CodeTask::PULL_REQUEST_CLOSED, 'question' => null]);

            return true;
        });

        if ($moved) {
            $this->tasks->note($task, CodeTaskNoteKind::PullRequestClosed, "PR #{$pullRequest->number} of {$task->label()} \"{$task->title}\" was closed without merging, so the task is blocked. "
                .'Ask Josh: go builds it again on a new PR; or drop it.');
        }
    }

    /**
     * Something happened on the PR: a building run is active, and it may have reached review.
     */
    private function changed(CodeTask $task): void
    {
        if ($task->status !== CodeTaskStatus::Building) {
            return;
        }

        $this->runs->active($task);
        $this->progress->check($task);
    }

    /**
     * CI went red while the task waits for Josh: he hears once per review.
     */
    private function ciTurnedRed(CodeTask $task, PullRequest $pullRequest): void
    {
        $told = $task->notes()->where('kind', CodeTaskNoteKind::CiFailing)->where('created_at', '>=', $task->status_changed_at)->exists();

        if (! $told) {
            $this->tasks->note($task, CodeTaskNoteKind::CiFailing, "CI turned red on PR #{$pullRequest->number} of {$task->label()} \"{$task->title}\", which waits for Josh's review ({$pullRequest->url}). "
                .'It stays in review; his go sends it back to be revised.');
        }
    }

    private function isJosh(?string $author): bool
    {
        return filled($author) && ! str_ends_with($author, '[bot]') && Orc::couldBe($author);
    }
}
