<?php

namespace App\Integrations\GitHub;

use App\Code\SourceIndexer;
use App\Enums\CommentKind;
use App\Models\Comment;
use App\Models\Document;
use App\Models\Integration;
use App\Models\Issue;
use App\Models\Milestone;
use App\Models\PullRequest;
use App\Models\Repository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Brings Donna's copy of one repo up to date with GitHub: milestones,
 * issues, pull requests, comments, checks and docs. Given a `since` it asks
 * only for what changed after it, which is the hourly catch-up; without one
 * it reads everything, which is the backfill. Either way it only reads, and
 * no model is involved.
 */
class RepositorySync
{
    /**
     * The issues each pull request closes. REST has no closing references,
     * so this one read goes through GraphQL. Nothing else does.
     */
    private const string PULL_REQUESTS_QUERY = <<<'GRAPHQL'
        query ($owner: String!, $name: String!, $after: String) {
          repository(owner: $owner, name: $name) {
            pullRequests(first: 50, after: $after, orderBy: {field: UPDATED_AT, direction: DESC}) {
              pageInfo { hasNextPage endCursor }
              nodes {
                number
                updatedAt
                closingIssuesReferences(first: 25) { nodes { number repository { nameWithOwner } } }
              }
            }
          }
        }
        GRAPHQL;

    private const string CLOSING_QUERY = <<<'GRAPHQL'
        query ($owner: String!, $name: String!, $number: Int!) {
          repository(owner: $owner, name: $name) {
            pullRequest(number: $number) {
              closingIssuesReferences(first: 25) { nodes { number repository { nameWithOwner } } }
            }
          }
        }
        GRAPHQL;

    public function __construct(
        private GitHub $github,
        private Importer $importer,
        private SourceIndexer $indexer,
    ) {}

    /**
     * Sync one repo. Everything is an upsert, so running it twice, or again
     * after it was cut short, does no harm.
     */
    public function sync(Repository $repository, ?CarbonImmutable $since = null): void
    {
        $installation = $this->installationFor($repository);
        $path = $this->path($repository);
        $started = now();
        $after = $since?->toIso8601ZuluString();

        // Milestones are few and always listed whole, so one GitHub no longer has is found here.
        $milestones = [];

        foreach ($this->github->list($installation, "{$path}/milestones", ['state' => 'all']) as $milestone) {
            $milestones[] = $this->importer->milestone($repository, $milestone, current: true)->id;
        }

        $repository->milestones()->whereNull('removed_at')->whereKeyNot($milestones)->get()
            ->each(fn (Milestone $milestone) => $this->importer->remove($milestone));

        // GitHub lists pull requests among the issues; they are read as pull requests below. Newest change
        // first throughout: an item updated while the pages are being read then moves to a page already
        // read, where the next catch-up finds it, instead of pushing an unread one past the page break.
        foreach ($this->github->list($installation, "{$path}/issues", array_filter(['state' => 'all', 'sort' => 'updated', 'direction' => 'desc', 'since' => $after])) as $issue) {
            if (! isset($issue['pull_request'])) {
                $this->importer->issue($repository, $issue, current: true);
            }
        }

        // This list takes no `since`, so a catch-up stops at the first one it has already seen.
        foreach ($this->github->list($installation, "{$path}/pulls", ['state' => 'all', 'sort' => 'updated', 'direction' => 'desc']) as $pullRequest) {
            if ($since !== null && CarbonImmutable::parse($pullRequest['updated_at'])->lessThan($since)) {
                break;
            }

            $this->importer->pullRequest($repository, $pullRequest);
        }

        foreach ($this->github->list($installation, "{$path}/issues/comments", array_filter(['sort' => 'updated', 'direction' => 'desc', 'since' => $after])) as $comment) {
            $this->comment($repository, CommentKind::Conversation, $comment, $comment['issue_url'] ?? '');
        }

        foreach ($this->github->list($installation, "{$path}/pulls/comments", array_filter(['sort' => 'updated', 'direction' => 'desc', 'since' => $after])) as $comment) {
            $this->comment($repository, CommentKind::ReviewComment, $comment, $comment['pull_request_url'] ?? '');
        }

        $this->pullRequestExtras($repository, $installation, $since);

        // A check finishing doesn't count as a change to its pull request, so every open one is asked about.
        $repository->pullRequests()->open()->get()->each(fn (PullRequest $pullRequest) => $this->checks($pullRequest->setRelation('repository', $repository)));

        $this->documents($repository);

        $repository->update(['synced_at' => $started]);
    }

    /**
     * Read the repo's tree on its default branch and bring the docs in line
     * with it. Only a file whose blob changed is fetched.
     */
    public function documents(Repository $repository): void
    {
        $installation = $this->installationFor($repository);
        $path = $this->path($repository);

        // An empty repo has no tree yet (409), and a branch can be gone (404).
        $tree = $repository->default_branch === null ? null : $this->github->find(
            $installation,
            "{$path}/git/trees/".rawurlencode($repository->default_branch),
            ['recursive' => 1],
        );

        if ($tree === null) {
            return;
        }

        $files = collect($tree['tree'] ?? [])->where('type', 'blob')->keyBy('path');
        $marketplace = DocumentPaths::isMarketplace($files->keys());
        $wanted = $files->filter(fn (array $file, string $filePath): bool => DocumentPaths::wanted($filePath, $marketplace));
        $existing = $repository->documents()->get()->keyBy('path');

        foreach ($wanted as $filePath => $file) {
            /** @var Document|null $document */
            $document = $existing->get($filePath);

            if ($document !== null && $document->blob_sha === $file['sha'] && $document->removed_at === null) {
                continue;
            }

            $document ??= new Document(['repository_id' => $repository->id, 'path' => $filePath]);

            $this->store($document->setRelation('repository', $repository), $installation, $path, $file);
        }

        // A listing GitHub cut short says nothing about what is missing from it.
        if ($tree['truncated'] ?? false) {
            Log::warning('GitHub cut a repo\'s file list short; no docs were marked removed.', ['repository' => $repository->fullName()]);

            return;
        }

        $existing->reject(fn (Document $document): bool => $wanted->has($document->path) || $document->removed_at !== null)
            ->each(function (Document $document): void {
                $document->update(['removed_at' => now()]);
                $this->indexer->forget($document);
            });
    }

    /**
     * Fetch the check runs and commit statuses on a pull request's current head commit.
     */
    public function checks(PullRequest $pullRequest): void
    {
        if (blank($pullRequest->head_sha)) {
            return;
        }

        $repository = $pullRequest->repository;
        $installation = $this->installationFor($repository);
        $commit = $this->path($repository)."/commits/{$pullRequest->head_sha}";

        foreach ($this->github->list($installation, "{$commit}/check-runs", key: 'check_runs') as $run) {
            $this->importer->checkRun($pullRequest, $run);
        }

        foreach ($this->github->list($installation, "{$commit}/statuses") as $status) {
            $this->importer->status($pullRequest, $pullRequest->head_sha, $status);
        }
    }

    /**
     * Ask which issues one pull request closes.
     */
    public function closingReferences(PullRequest $pullRequest): void
    {
        $repository = $pullRequest->repository;

        $data = $this->github->graphql($this->installationFor($repository), self::CLOSING_QUERY, [
            'owner' => $repository->owner,
            'name' => $repository->name,
            'number' => $pullRequest->number,
        ]);

        $this->importer->closes($pullRequest, $this->references($data['repository']['pullRequest']['closingIssuesReferences']['nodes'] ?? []));
    }

    /**
     * One issue, one pull request or one review, fetched fresh: for a
     * webhook whose payload can't be trusted to be the latest.
     *
     * @return array<string, mixed>|null Null when it is no longer there.
     */
    public function fetch(Repository $repository, string $what): ?array
    {
        return $this->github->find($this->installationFor($repository), $this->path($repository)."/{$what}");
    }

    /**
     * Every issue number and comment ID GitHub still has for a repo. A
     * deletion doesn't show up as an update, so the weekly sweep compares
     * these with what Donna holds.
     *
     * @return array{issues: list<int>, comments: list<string>, review_comments: list<string>}
     */
    public function inventory(Repository $repository): array
    {
        $installation = $this->installationFor($repository);
        $path = $this->path($repository);

        $issues = [];

        foreach ($this->github->list($installation, "{$path}/issues", ['state' => 'all']) as $issue) {
            if (! isset($issue['pull_request'])) {
                $issues[] = (int) $issue['number'];
            }
        }

        $ids = fn (string $list): array => array_map(
            fn (array $comment): string => (string) $comment['id'],
            iterator_to_array($this->github->list($installation, "{$path}/{$list}"), false),
        );

        return ['issues' => $issues, 'comments' => $ids('issues/comments'), 'review_comments' => $ids('pulls/comments')];
    }

    /**
     * Closing references and reviews for the repo's pull requests, newest
     * change first, stopping at `since`.
     */
    private function pullRequestExtras(Repository $repository, int $installation, ?CarbonImmutable $since): void
    {
        $pullRequests = $repository->pullRequests()->get()->keyBy('number');
        $after = null;

        if ($pullRequests->isEmpty()) {
            return;
        }

        do {
            $page = $this->github->graphql($installation, self::PULL_REQUESTS_QUERY, [
                'owner' => $repository->owner,
                'name' => $repository->name,
                'after' => $after,
            ])['repository']['pullRequests'] ?? ['nodes' => [], 'pageInfo' => ['hasNextPage' => false]];

            foreach ($page['nodes'] as $node) {
                if ($since !== null && CarbonImmutable::parse($node['updatedAt'])->lessThan($since)) {
                    return;
                }

                /** @var PullRequest|null $pullRequest */
                $pullRequest = $pullRequests->get($node['number']);

                if ($pullRequest === null) {
                    continue;
                }

                $pullRequest->setRelation('repository', $repository);

                $this->importer->closes($pullRequest, $this->references($node['closingIssuesReferences']['nodes'] ?? []));

                // Reviews have no repo-wide list, so they are read for each pull request that changed.
                foreach ($this->github->list($installation, $this->path($repository)."/pulls/{$pullRequest->number}/reviews") as $review) {
                    $this->importer->review($pullRequest, $review);
                }
            }

            $after = $page['pageInfo']['endCursor'] ?? null;
        } while ($page['pageInfo']['hasNextPage'] ?? false);
    }

    /**
     * File a comment under the issue or pull request its address names.
     *
     * @param  array<string, mixed>  $payload
     */
    private function comment(Repository $repository, CommentKind $kind, array $payload, string $parentUrl): ?Comment
    {
        $number = (int) basename($parentUrl);

        $on = $kind === CommentKind::ReviewComment
            ? $repository->pullRequests()->where('number', $number)->first()
            : ($repository->issues()->where('number', $number)->first() ?? $repository->pullRequests()->where('number', $number)->first());

        return $on === null ? null : $this->importer->comment($on->setRelation('repository', $repository), $kind, $payload, current: true);
    }

    /**
     * Store one doc's text, or the reason it isn't stored.
     *
     * @param  array<string, mixed>  $file  Its entry in the tree.
     */
    private function store(Document $document, int $installation, string $path, array $file): void
    {
        $size = (int) ($file['size'] ?? 0);
        $body = null;
        $skipped = null;

        if ($size > config('donna.github.document_max_bytes')) {
            $skipped = 'too_large';
        } else {
            $blob = $this->github->get($installation, "{$path}/git/blobs/{$file['sha']}");
            $body = base64_decode(str_replace("\n", '', (string) ($blob['content'] ?? '')), true);

            if ($body === false || ! mb_check_encoding($body, 'UTF-8') || str_contains($body, "\0")) {
                [$body, $skipped] = [null, 'not_text'];
            }
        }

        $document->fill([
            'blob_sha' => $file['sha'],
            'body' => $body,
            'size_bytes' => $size,
            'skipped_reason' => $skipped,
            'removed_at' => null,
        ])->save();

        $this->indexer->sync($document);
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @return list<array{repository: string, number: int}>
     */
    private function references(array $nodes): array
    {
        return array_map(fn (array $node): array => [
            'repository' => $node['repository']['nameWithOwner'],
            'number' => (int) $node['number'],
        ], $nodes);
    }

    private function path(Repository $repository): string
    {
        return '/repos/'.rawurlencode($repository->owner).'/'.rawurlencode($repository->name);
    }

    /**
     * The installation that can read a repo: the one on its owner's account.
     */
    private function installationFor(Repository $repository): int
    {
        $integration = $repository->integration ?? Integration::github();

        return (new Installations($integration))->forAccount($repository->owner)
            ?? throw new RuntimeException("Donna's GitHub App isn't installed on {$repository->owner} any more.");
    }
}
