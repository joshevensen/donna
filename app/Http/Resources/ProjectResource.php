<?php

namespace App\Http\Resources;

use App\Code\ProjectLine;
use App\Enums\PersonKind;
use App\Models\PullRequest;
use App\Models\Repository;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A project with where its code stands: its repos, its open issues and how
 * many have a pull request, each open pull request with its CI, and how
 * many tasks and drafts its queue holds. All of it counted by code.
 *
 * @mixin ProjectLine
 */
class ProjectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $project = $this->project;

        return [
            'id' => $project->id,
            'name' => $project->name,
            'tier' => $project->tier,
            'status' => $project->status,
            // Josh's own projects need no owner; only someone else's is named.
            'owner' => $project->owner?->kind === PersonKind::Self ? null : $project->owner?->name,
            'summary' => $project->summary,
            // Each with its page on GitHub: a repo on a project card is a link there.
            'repositories' => $this->repositories->map(fn (Repository $repository): array => [...Refs::repository($repository), 'url' => $repository->url])->all(),
            'open_issues' => $this->openIssues(),
            'open_issues_with_pr' => $this->openIssuesWithPullRequest(),
            'pull_requests' => $this->pullRequests->map(fn (PullRequest $pullRequest): array => Refs::pullRequest($pullRequest))->all(),
            'task_count' => $project->task_count,
            'draft_count' => $project->draft_count,
        ];
    }
}
