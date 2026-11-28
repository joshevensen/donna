<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\IssueState;
use App\Enums\PullRequestState;
use App\Http\Controllers\Controller;
use App\Http\Requests\ShowRepositoryRequest;
use App\Http\Resources\RepositoryResource;
use App\Models\Repository;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Josh's repos, as Donna has them synced. Read-only: nothing here reaches
 * GitHub or a model.
 */
class RepositoryController extends Controller
{
    /**
     * Every repo Donna lists, for `/repos`: those in a project Josh tracks
     * first, by project then name, and the rest after.
     */
    public function index(): AnonymousResourceCollection
    {
        $repositories = Repository::query()
            ->active()
            ->with('project')
            ->get()
            ->sortBy(fn (Repository $repository): array => $repository->isInProject()
                ? [0, mb_strtolower($repository->project->name), mb_strtolower($repository->name)]
                : [1, '', mb_strtolower($repository->displayName())])
            ->values();

        return RepositoryResource::collection($repositories);
    }

    /**
     * One repo with its docs, open issues and open pull requests. With
     * `closed=1`, also a page of the closed ones, most recently closed first.
     */
    public function show(ShowRepositoryRequest $request, Repository $repository): RepositoryResource
    {
        abort_unless($repository->isActive(), 404);

        $repository->load('project');

        $closed = null;

        if ($request->boolean('closed')) {
            $perPage = config('donna.github.closed_per_page');
            $page = $request->integer('page', 1);

            // One more than a page of each says whether there is another page.
            $issues = $repository->issues()->present()->where('state', IssueState::Closed)
                ->with(['milestone', 'pullRequests.checks'])
                ->orderByRaw('closed_at desc nulls last')->orderByDesc('id')
                ->offset(($page - 1) * $perPage)->limit($perPage + 1)->get();

            $pullRequests = $repository->pullRequests()->whereNot('state', PullRequestState::Open)
                ->with('checks')
                ->orderByRaw('closed_at desc nulls last')->orderByDesc('id')
                ->offset(($page - 1) * $perPage)->limit($perPage + 1)->get();

            $closed = [
                'issues' => $issues->take($perPage),
                'pullRequests' => $pullRequests->take($perPage),
                'nextPage' => $issues->count() > $perPage || $pullRequests->count() > $perPage ? $page + 1 : null,
            ];
        }

        return (new RepositoryResource($repository))->withContents(
            documents: $repository->documents()->present()->orderBy('path')->get(['id', 'path', 'skipped_reason']),
            issues: $repository->issues()->open()->with(['milestone', 'pullRequests.checks'])->orderBy('number')->get(),
            pullRequests: $repository->pullRequests()->open()->with('checks')->orderBy('number')->get(),
            closed: $closed,
        );
    }
}
