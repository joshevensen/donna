<?php

namespace App\Http\Resources;

use App\Models\Check;
use App\Models\Comment;
use App\Models\Issue;
use App\Models\PullRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A pull request as it is on the host, with the issues it closes and its
 * CI: the checks on its latest commit, and what they add up to.
 *
 * @mixin PullRequest
 */
class PullRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => 'pull_request',
            'number' => $this->number,
            'title' => $this->title,
            'body' => (string) $this->body,
            'state' => $this->state,
            'draft' => $this->draft,
            'author' => $this->author,
            'assignees' => $this->assignees,
            'milestone' => Refs::milestone($this->milestone),
            'head_branch' => (string) $this->head_branch,
            'base_branch' => (string) $this->base_branch,
            'head_sha' => (string) $this->head_sha,
            'url' => $this->url,
            'opened_at' => $this->opened_at,
            'closed_at' => $this->closed_at,
            'merged_at' => $this->merged_at,
            'repository' => Refs::repository($this->repository),
            'issues' => $this->issues->whereNull('removed_at')->sortBy('number')->values()->map(fn (Issue $issue): array => Refs::issue($issue))->all(),
            'ci' => $this->ci(),
            'checks' => $this->currentChecks()->map(fn (Check $check): array => Refs::check($check))->all(),
            'comments' => $this->comments->map(fn (Comment $comment): array => Refs::comment($comment))->all(),
        ];
    }
}
