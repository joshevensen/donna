<?php

namespace App\Code;

use App\Enums\IssueState;
use App\Enums\PullRequestState;
use App\Models\Issue;
use App\Models\PullRequest;
use App\Models\Repository;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Searches issues and pull requests with filters. Every filter is a query:
 * which are open, which carry a label, what is left before a date.
 */
class WorkFinder
{
    /**
     * @param  Collection<int, Repository>  $repositories  Where to look.
     * @param  array{kind?: string|null, state?: string|null, label?: string|null, milestone?: string|null, due_before?: string|null, assignee?: string|null, author?: string|null, text?: string|null}  $filters
     * @return Collection<int, Issue|PullRequest> Newest change first.
     */
    public function find(Collection $repositories, array $filters, int $limit): Collection
    {
        $kind = $filters['kind'] ?? 'any';
        $state = $filters['state'] ?? 'open';
        $ids = $repositories->modelKeys();
        $byId = $repositories->keyBy('id');

        $issues = $kind === 'pull_request' || $state === 'merged' ? collect() : $this->filtered(Issue::query()->present(), $ids, $filters)
            ->when($state !== 'all', fn (Builder $query) => $query->where('state', $state === 'open' ? IssueState::Open : IssueState::Closed))
            ->when(filled($filters['label'] ?? null), fn (Builder $query) => $query->whereRaw(
                'exists (select 1 from jsonb_array_elements_text(labels) as label where lower(label) = ?)',
                [mb_strtolower($filters['label'])],
            ))
            ->with(['milestone', 'pullRequests.checks'])
            ->latest('external_updated_at')
            ->limit($limit)
            ->get();

        // Pull requests carry no labels here, so a label filter is a question about issues.
        $pullRequests = $kind === 'issue' || filled($filters['label'] ?? null) ? collect() : $this->filtered(PullRequest::query(), $ids, $filters)
            ->when($state !== 'all', fn (Builder $query) => $query->whereIn('state', match ($state) {
                'open' => [PullRequestState::Open],
                'merged' => [PullRequestState::Merged],
                default => [PullRequestState::Closed, PullRequestState::Merged],
            }))
            ->with(['milestone', 'checks', 'issues'])
            ->latest('external_updated_at')
            ->limit($limit)
            ->get();

        return collect([...$issues, ...$pullRequests])
            ->each(fn (Issue|PullRequest $item) => $item->setRelation('repository', $byId[$item->repository_id]))
            ->sortByDesc('external_updated_at')
            ->take($limit)
            ->values();
    }

    /**
     * The filters issues and pull requests share.
     *
     * @template TModel of Issue|PullRequest
     *
     * @param  Builder<TModel>  $query
     * @param  list<int>  $repositoryIds
     * @param  array<string, string|null>  $filters
     * @return Builder<TModel>
     */
    private function filtered(Builder $query, array $repositoryIds, array $filters): Builder
    {
        $like = fn (string $value): string => '%'.addcslashes(mb_strtolower($value), '%_\\').'%';

        return $query
            ->whereIn('repository_id', $repositoryIds)
            ->when(filled($filters['milestone'] ?? null), fn (Builder $query) => $query->whereHas('milestone', fn (Builder $milestone) => $milestone
                ->whereNull('removed_at')
                ->whereRaw('lower(title) like ?', [$like($filters['milestone'])])))
            ->when(filled($filters['due_before'] ?? null), fn (Builder $query) => $query->whereHas('milestone', fn (Builder $milestone) => $milestone
                ->whereNull('removed_at')
                ->where('due_on', '<', CarbonImmutable::parse($filters['due_before'])->addDay()->startOfDay())))
            ->when(filled($filters['assignee'] ?? null), fn (Builder $query) => $query->whereRaw(
                'exists (select 1 from jsonb_array_elements_text(assignees) as assignee where lower(assignee) = ?)',
                [mb_strtolower(ltrim($filters['assignee'], '@'))],
            ))
            ->when(filled($filters['author'] ?? null), fn (Builder $query) => $query->whereRaw('lower(author) = ?', [mb_strtolower(ltrim($filters['author'], '@'))]))
            ->when(filled($filters['text'] ?? null), fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereRaw('lower(title) like ?', [$like($filters['text'])])
                ->orWhereRaw('lower(coalesce(body, \'\')) like ?', [$like($filters['text'])])));
    }
}
