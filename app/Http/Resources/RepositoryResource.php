<?php

namespace App\Http\Resources;

use App\Models\Document;
use App\Models\Issue;
use App\Models\PullRequest;
use App\Models\Repository;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * A repo as `/repos` lists it. `withContents()` adds what the viewer's tabs
 * draw: its docs, its open issues grouped by milestone, and its open pull
 * requests, and a page of closed ones when asked.
 *
 * @mixin Repository
 */
class RepositoryResource extends JsonResource
{
    /**
     * @var array{documents: Collection<int, Document>, issues: Collection<int, Issue>, pullRequests: Collection<int, PullRequest>, closed: array{issues: Collection<int, Issue>, pullRequests: Collection<int, PullRequest>, nextPage: int|null}|null}|null
     */
    private ?array $contents = null;

    /**
     * @param  Collection<int, Document>  $documents
     * @param  Collection<int, Issue>  $issues  Open, each with its milestone and linked pull requests.
     * @param  Collection<int, PullRequest>  $pullRequests  Open, each with its checks.
     * @param  array{issues: Collection<int, Issue>, pullRequests: Collection<int, PullRequest>, nextPage: int|null}|null  $closed
     */
    public function withContents(Collection $documents, Collection $issues, Collection $pullRequests, ?array $closed = null): static
    {
        $this->contents = ['documents' => $documents, 'issues' => $issues, 'pullRequests' => $pullRequests, 'closed' => $closed];

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->displayName(),
            'owner' => $this->owner,
            'private' => $this->private,
            'description' => $this->description,
            'url' => $this->url,
            'pushed_at' => $this->pushed_at,
            // Whatever its status: the app groups a repo under a project only once Josh tracks it.
            'project' => $this->project === null ? null : [
                'id' => $this->project->id,
                'name' => $this->project->name,
                'status' => $this->project->status,
            ],
            $this->mergeWhen($this->contents !== null, fn (): array => $this->contents()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function contents(): array
    {
        ['documents' => $documents, 'issues' => $issues, 'pullRequests' => $pullRequests, 'closed' => $closed] = $this->contents;

        return [
            'default_branch' => $this->default_branch,
            'documents' => $documents->map(fn (Document $document): array => [
                'id' => $document->id,
                'path' => $document->path,
                'skipped' => $document->skipped_reason !== null,
            ])->values()->all(),
            'issue_groups' => $this->groups($issues),
            'pull_requests' => $pullRequests->map(fn (PullRequest $pullRequest): array => Refs::listedPullRequest($pullRequest))->values()->all(),
            $this->mergeWhen($closed !== null, fn (): array => ['closed' => [
                'issues' => $closed['issues']->map(fn (Issue $issue): array => Refs::listedIssue($issue))->values()->all(),
                'pull_requests' => $closed['pullRequests']->map(fn (PullRequest $pullRequest): array => Refs::listedPullRequest($pullRequest))->values()->all(),
                'next_page' => $closed['nextPage'],
            ]]),
        ];
    }

    /**
     * Open issues by milestone: the soonest due first, then milestones with
     * no date, and issues in no milestone last.
     *
     * @param  Collection<int, Issue>  $issues
     * @return list<array{milestone: array<string, mixed>|null, issues: list<array<string, mixed>>}>
     */
    private function groups(Collection $issues): array
    {
        return $issues
            ->groupBy(fn (Issue $issue): int => Refs::milestone($issue->milestone) === null ? 0 : $issue->milestone_id)
            ->sortBy(function (Collection $group): array {
                $milestone = Refs::milestone($group->first()->milestone);

                // No milestone last; undated after dated; then by date and name.
                return [$milestone === null ? 2 : ($milestone['due_on'] === null ? 1 : 0), $milestone['due_on'] ?? '', mb_strtolower($milestone['title'] ?? '')];
            })
            ->map(fn (Collection $group): array => [
                'milestone' => Refs::milestone($group->first()->milestone),
                'issues' => $group->sortBy('number')->values()->map(fn (Issue $issue): array => Refs::listedIssue($issue))->all(),
            ])
            ->values()
            ->all();
    }
}
