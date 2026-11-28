<?php

namespace App\Code;

use App\Models\Issue;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\PullRequest;
use App\Models\Repository;
use Illuminate\Database\Eloquent\Collection;

/**
 * Where one project's code stands, across all of its repos: counted and
 * collected by code, the same for `/projects` as for Donna.
 */
final readonly class ProjectLine
{
    /**
     * @param  Collection<int, Repository>  $repositories  Its repos, by name.
     * @param  Collection<int, Issue>  $issues  Its open issues, each with its linked pull requests and milestone.
     * @param  Collection<int, PullRequest>  $pullRequests  Its open pull requests, each with its checks and repo.
     * @param  Collection<int, Milestone>  $milestones  Its open milestones, soonest due first.
     */
    public function __construct(
        public Project $project,
        public Collection $repositories,
        public Collection $issues,
        public Collection $pullRequests,
        public Collection $milestones,
    ) {}

    public function openIssues(): int
    {
        return $this->issues->count();
    }

    /**
     * Open issues that an open pull request closes.
     */
    public function openIssuesWithPullRequest(): int
    {
        return $this->issues->filter(fn (Issue $issue): bool => $issue->pullRequests->contains(fn (PullRequest $pullRequest): bool => $pullRequest->isOpen()))->count();
    }

    /**
     * How many open issues are left in a milestone.
     */
    public function openIn(Milestone $milestone): int
    {
        return $this->issues->where('milestone_id', $milestone->id)->count();
    }
}
