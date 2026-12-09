<?php

namespace App\Code;

use App\Enums\CodeTaskStatus;
use App\Enums\MilestoneState;
use App\Enums\ProjectStatus;
use App\Models\Issue;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\PullRequest;
use App\Models\Repository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * "What's the state of my projects?", answered by queries. A project can
 * have several repos, and its line covers all of them. No model is asked.
 */
class ProjectLines
{
    /**
     * A line for every project that hasn't been dropped, by name.
     *
     * @return Collection<int, ProjectLine>
     */
    public function all(): Collection
    {
        $projects = Project::query()
            ->with('owner')
            ->whereNot('status', ProjectStatus::Dropped)
            ->orderByRaw('lower(name)')
            ->get();

        return $this->lines($projects);
    }

    public function for(Project $project): ProjectLine
    {
        return $this->lines(Collection::make([$project]))->first();
    }

    /**
     * Active repos that are not part of a project Josh tracks.
     *
     * @return Collection<int, Repository>
     */
    public function unlinked(): Collection
    {
        return Repository::query()
            ->active()
            ->with('project')
            ->byName()
            ->get()
            ->reject(fn (Repository $repository): bool => $repository->isInProject())
            ->values();
    }

    /**
     * @param  Collection<int, Project>  $projects
     * @return Collection<int, ProjectLine>
     */
    private function lines(Collection $projects): Collection
    {
        // Each project's queue, counted in one query: what is in flight is a task, drafts and ideas are drafts, finished work neither.
        $projects->loadCount([
            'codeTasks as task_count' => fn (Builder $query) => $query->whereIn('status', [
                CodeTaskStatus::Ready, CodeTaskStatus::Building, CodeTaskStatus::Blocked, CodeTaskStatus::Review, CodeTaskStatus::Revise,
            ]),
            'codeTasks as draft_count' => fn (Builder $query) => $query->whereIn('status', [CodeTaskStatus::Draft, CodeTaskStatus::Idea]),
        ]);

        // A proposal holds the repos it is for, but they aren't the project's until Josh agrees.
        $tracked = $projects->filter(fn (Project $project): bool => $project->isTracked());

        $repositories = Repository::query()->active()->whereIn('project_id', $tracked->modelKeys())->byName()->get();

        $issues = Issue::query()
            ->open()
            ->whereIn('repository_id', $repositories->modelKeys())
            ->with(['pullRequests.checks', 'milestone'])
            ->orderBy('number')
            ->get();

        $pullRequests = PullRequest::query()
            ->open()
            ->whereIn('repository_id', $repositories->modelKeys())
            ->with('checks')
            ->orderBy('number')
            ->get();

        $milestones = Milestone::query()
            ->whereIn('repository_id', $repositories->modelKeys())
            ->where('state', MilestoneState::Open)
            ->whereNull('removed_at')
            ->orderByRaw('due_on is null, due_on, lower(title)')
            ->get();

        // Each row knows its repo without another query.
        $byId = $repositories->keyBy('id');
        $issues->each(fn (Issue $issue) => $issue->setRelation('repository', $byId[$issue->repository_id]));
        $pullRequests->each(fn (PullRequest $pullRequest) => $pullRequest->setRelation('repository', $byId[$pullRequest->repository_id]));

        // Repo by repo, then by number: a number means nothing without its repo.
        $inOrder = fn (Issue|PullRequest $item): array => [$item->repository->name, $item->number];
        $issues = $issues->sortBy($inOrder)->values();
        $pullRequests = $pullRequests->sortBy($inOrder)->values();

        return $projects->map(function (Project $project) use ($repositories, $issues, $pullRequests, $milestones): ProjectLine {
            $own = $repositories->where('project_id', $project->id)->values();
            $ids = $own->modelKeys();

            return new ProjectLine(
                project: $project,
                repositories: $own,
                issues: $issues->whereIn('repository_id', $ids)->values(),
                pullRequests: $pullRequests->whereIn('repository_id', $ids)->values(),
                milestones: $milestones->whereIn('repository_id', $ids)->values(),
            );
        })->values()->pipe(fn ($lines) => Collection::make($lines));
    }
}
