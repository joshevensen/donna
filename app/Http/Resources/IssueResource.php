<?php

namespace App\Http\Resources;

use App\Models\Comment;
use App\Models\Issue;
use App\Models\PullRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An issue as it is on the host: its text as written, its comments in
 * order, and the pull requests that close it with their CI.
 *
 * @mixin Issue
 */
class IssueResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => 'issue',
            'number' => $this->number,
            'title' => $this->title,
            'body' => (string) $this->body,
            'state' => $this->state,
            'labels' => $this->labels,
            'author' => $this->author,
            'assignees' => $this->assignees,
            'milestone' => Refs::milestone($this->milestone),
            'url' => $this->url,
            'opened_at' => $this->opened_at,
            'closed_at' => $this->closed_at,
            'repository' => Refs::repository($this->repository),
            'pull_requests' => $this->pullRequests->sortBy('number')->values()->map(fn (PullRequest $pullRequest): array => Refs::pullRequest($pullRequest))->all(),
            'comments' => $this->comments->map(fn (Comment $comment): array => Refs::comment($comment))->all(),
        ];
    }
}
