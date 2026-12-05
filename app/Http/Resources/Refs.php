<?php

namespace App\Http\Resources;

use App\Integrations\GitHub\Orc;
use App\Integrations\GitHub\RunMarker;
use App\Models\Check;
use App\Models\Comment;
use App\Models\Issue;
use App\Models\Milestone;
use App\Models\PullRequest;
use App\Models\Repository;

/**
 * The small shapes the code-project resources share: a repo, a milestone, an
 * issue or a pull request as it is named inside something else.
 */
class Refs
{
    /**
     * @return array{id: int, name: string}
     */
    public static function repository(Repository $repository): array
    {
        return ['id' => $repository->id, 'name' => $repository->displayName()];
    }

    /**
     * @return array{id: int, title: string, due_on: string|null}|null
     */
    public static function milestone(?Milestone $milestone): ?array
    {
        return $milestone === null || $milestone->removed_at !== null ? null : [
            'id' => $milestone->id,
            'title' => $milestone->title,
            'due_on' => $milestone->dueDate(),
        ];
    }

    /**
     * A pull request as it is named on a project's line or an issue: with its CI, worked out by code.
     *
     * @return array<string, mixed>
     */
    public static function pullRequest(PullRequest $pullRequest): array
    {
        return [
            'id' => $pullRequest->id,
            'number' => $pullRequest->number,
            'title' => $pullRequest->title,
            'state' => $pullRequest->state,
            'draft' => $pullRequest->draft,
            'ci' => $pullRequest->ci(),
            'repository' => self::repository($pullRequest->repository),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function issue(Issue $issue): array
    {
        return [
            'id' => $issue->id,
            'number' => $issue->number,
            'title' => $issue->title,
            'state' => $issue->state,
            'repository' => self::repository($issue->repository),
        ];
    }

    /**
     * An issue in a repo's list: its labels, milestone and the pull requests that close it.
     *
     * @return array<string, mixed>
     */
    public static function listedIssue(Issue $issue): array
    {
        return [
            'id' => $issue->id,
            'number' => $issue->number,
            'title' => $issue->title,
            'state' => $issue->state,
            'labels' => $issue->labels,
            'milestone' => self::milestone($issue->milestone),
            'pull_requests' => $issue->pullRequests->sortBy('number')->values()->map(fn (PullRequest $pullRequest): array => [
                'id' => $pullRequest->id,
                'number' => $pullRequest->number,
                'state' => $pullRequest->state,
                'ci' => $pullRequest->ci(),
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function listedPullRequest(PullRequest $pullRequest): array
    {
        return [
            'id' => $pullRequest->id,
            'number' => $pullRequest->number,
            'title' => $pullRequest->title,
            'state' => $pullRequest->state,
            'draft' => $pullRequest->draft,
            'ci' => $pullRequest->ci(),
        ];
    }

    /**
     * A comment as the viewer draws it. Orc's own, and a build run's, are marked, so they can be drawn quieter.
     *
     * @return array<string, mixed>
     */
    public static function comment(Comment $comment): array
    {
        return [
            'id' => $comment->id,
            'kind' => $comment->kind,
            'author' => $comment->author ?? 'someone',
            'body' => (string) $comment->body,
            'orc' => Orc::wrote($comment->body, $comment->author),
            'run' => RunMarker::wrote($comment->body, $comment->author),
            'path' => $comment->path,
            'line' => $comment->line,
            'url' => $comment->url,
            'posted_at' => $comment->posted_at,
        ];
    }

    /**
     * One check on a pull request's latest commit, with what happened to it in a word.
     *
     * @return array{name: string, state: string, url: string|null, seconds: int|null}
     */
    public static function check(Check $check): array
    {
        return [
            'name' => $check->name,
            'state' => $check->state(),
            'url' => $check->url,
            'seconds' => $check->seconds(),
        ];
    }
}
