<?php

namespace App\Integrations\GitHub;

use App\Enums\CommentKind;
use App\Integrations\GitHub\Jobs\SyncInstallation;
use App\Integrations\GitHub\Jobs\SyncRepository;
use App\Models\Comment;
use App\Models\Integration;
use App\Models\Issue;
use App\Models\PullRequest;
use App\Models\Repository;
use App\Models\WebhookDelivery;
use Illuminate\Support\Collection;

/**
 * Applies one webhook event to Donna's tables. What each event carries is
 * mapped by the Importer; this decides which row it is about and what else
 * has to be fetched.
 *
 * An event whose payload has no `updated_at` (a review, a check run) is
 * only a signal: the item is fetched fresh from the API instead of being
 * applied as it arrived, because there is no telling whether it is the latest.
 */
class WebhookHandler
{
    public function __construct(
        private Importer $importer,
        private RepositorySync $sync,
    ) {}

    public function apply(WebhookDelivery $delivery): void
    {
        $payload = $delivery->payload;
        $integration = $delivery->integration;
        $action = $payload['action'] ?? null;

        if ($delivery->event === 'installation') {
            $this->installation($integration, $payload, $action);

            return;
        }

        if ($delivery->event === 'installation_repositories') {
            $this->installationRepositories($integration, $payload);

            return;
        }

        if (! isset($payload['repository'])) {
            return;
        }

        if ($delivery->event === 'repository') {
            $this->repositoryEvent($integration, $payload, $action);

            return;
        }

        $repository = $this->repository($integration, $payload['repository']);

        if ($repository === null) {
            return;
        }

        match ($delivery->event) {
            'push' => $this->push($repository, $payload),
            'milestone' => $this->milestone($repository, $payload, $action),
            'issues' => $this->issue($integration, $repository, $payload, $action),
            'issue_comment' => $this->issueComment($repository, $payload, $action),
            'pull_request' => $this->pullRequest($repository, $payload, $action),
            'pull_request_review' => $this->review($repository, $payload),
            'pull_request_review_comment' => $this->reviewComment($repository, $payload, $action),
            'check_run' => $this->checkRun($repository, $payload),
            'check_suite' => $this->checkSuite($repository, $payload, $action),
            'status' => $this->status($repository, $payload),
            default => null,
        };
    }

    /**
     * The App was installed on an account, or taken off it.
     *
     * @param  array<string, mixed>  $payload
     */
    private function installation(Integration $integration, array $payload, ?string $action): void
    {
        $installationId = (int) $payload['installation']['id'];
        $installations = new Installations($integration);

        if (in_array($action, ['deleted', 'suspend'], true)) {
            $account = $installations->all()[(string) $installationId]['account'] ?? null;
            $installations->remove($installationId);

            if ($account !== null) {
                $integration->repositories()->whereRaw('lower(owner) = ?', [mb_strtolower($account)])->whereNull('removed_at')->update(['removed_at' => now()]);
            }

            return;
        }

        // The backfill: everything this installation can see.
        SyncInstallation::dispatch($installationId, full: true);
    }

    /**
     * Repos were added to an installation or taken out of it.
     *
     * @param  array<string, mixed>  $payload
     */
    private function installationRepositories(Integration $integration, array $payload): void
    {
        $removed = array_map(fn (array $repository): string => (string) $repository['id'], $payload['repositories_removed'] ?? []);

        $integration->repositories()->whereIn('external_id', $removed)->whereNull('removed_at')->update(['removed_at' => now()]);

        if (($payload['repositories_added'] ?? []) !== []) {
            SyncInstallation::dispatch((int) $payload['installation']['id']);
        }
    }

    /**
     * A repo was created, renamed, archived, unarchived or deleted.
     *
     * @param  array<string, mixed>  $payload
     */
    private function repositoryEvent(Integration $integration, array $payload, ?string $action): void
    {
        if ($action === 'deleted') {
            $integration->repositories()->where('external_id', (string) $payload['repository']['id'])->whereNull('removed_at')->update(['removed_at' => now()]);

            return;
        }

        $known = $integration->repositories()->where('external_id', (string) $payload['repository']['id'])->first();
        $wasActive = $known?->isActive() ?? false;

        $repository = $this->importer->repository($integration, $payload['repository']);

        // New, or back from the archive: there is reading to catch up on.
        if ($repository !== null && $repository->isActive() && ! $wasActive) {
            SyncRepository::dispatch($repository->id, $repository->synced_at?->toIso8601ZuluString());
        }
    }

    /**
     * A push to the default branch may have changed the docs.
     *
     * @param  array<string, mixed>  $payload
     */
    private function push(Repository $repository, array $payload): void
    {
        if (($payload['ref'] ?? null) !== "refs/heads/{$repository->default_branch}" || ($payload['deleted'] ?? false)) {
            return;
        }

        $repository->update(['pushed_at' => now()]);

        $this->sync->documents($repository);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function milestone(Repository $repository, array $payload, ?string $action): void
    {
        if ($action === 'deleted') {
            $milestone = $repository->milestones()->where('number', $payload['milestone']['number'])->first();

            if ($milestone !== null) {
                $this->importer->remove($milestone);
                $repository->issues()->where('milestone_id', $milestone->id)->update(['milestone_id' => null]);
                $repository->pullRequests()->where('milestone_id', $milestone->id)->update(['milestone_id' => null]);
            }

            return;
        }

        $this->importer->milestone($repository, $payload['milestone']);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function issue(Integration $integration, Repository $repository, array $payload, ?string $action): void
    {
        if (isset($payload['issue']['pull_request'])) {
            return;
        }

        if ($action === 'deleted') {
            $repository->issues()->where('number', $payload['issue']['number'])->get()
                ->each(fn (Issue $issue) => $this->importer->remove($issue));

            return;
        }

        if ($action === 'transferred') {
            $issue = $repository->issues()->where('number', $payload['issue']['number'])->first();

            if ($issue !== null) {
                $destination = $integration->repositories()->where('external_id', (string) ($payload['changes']['new_repository']['id'] ?? ''))->first();

                $this->importer->transfer($issue, $destination, $payload['changes']['new_issue'] ?? []);
            }

            return;
        }

        $this->importer->issue($repository, $payload['issue']);
    }

    /**
     * A comment in the conversation of an issue or a pull request.
     *
     * @param  array<string, mixed>  $payload
     */
    private function issueComment(Repository $repository, array $payload, ?string $action): void
    {
        $on = isset($payload['issue']['pull_request'])
            ? $this->pullRequestNumbered($repository, (int) $payload['issue']['number'])
            : $this->importer->issue($repository, $payload['issue']);

        if ($on === null) {
            return;
        }

        if ($action === 'deleted') {
            $this->removeComment($on, CommentKind::Conversation, (string) $payload['comment']['id']);

            return;
        }

        $this->importer->comment($on->setRelation('repository', $repository), CommentKind::Conversation, $payload['comment']);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function pullRequest(Repository $repository, array $payload, ?string $action): void
    {
        $pullRequest = $this->importer->pullRequest($repository, $payload['pull_request'])->setRelation('repository', $repository);

        // What it closes can change with its description; a new head commit has its own checks.
        if (in_array($action, ['opened', 'edited', 'reopened', 'closed', 'synchronize', 'ready_for_review'], true)) {
            $this->sync->closingReferences($pullRequest);
        }

        if (in_array($action, ['opened', 'reopened', 'synchronize'], true)) {
            $this->sync->checks($pullRequest);
        }
    }

    /**
     * A review was submitted, edited or dismissed. Fetched fresh.
     *
     * @param  array<string, mixed>  $payload
     */
    private function review(Repository $repository, array $payload): void
    {
        $pullRequest = $this->importer->pullRequest($repository, $payload['pull_request'])->setRelation('repository', $repository);
        $reviewId = (string) $payload['review']['id'];

        $fresh = $this->sync->fetch($repository, "pulls/{$pullRequest->number}/reviews/{$reviewId}");

        if ($fresh === null) {
            $this->removeComment($pullRequest, CommentKind::Review, $reviewId);

            return;
        }

        $this->importer->review($pullRequest, $fresh);
    }

    /**
     * A comment on a line of a pull request's diff.
     *
     * @param  array<string, mixed>  $payload
     */
    private function reviewComment(Repository $repository, array $payload, ?string $action): void
    {
        $pullRequest = $this->importer->pullRequest($repository, $payload['pull_request'])->setRelation('repository', $repository);

        if ($action === 'deleted') {
            $this->removeComment($pullRequest, CommentKind::ReviewComment, (string) $payload['comment']['id']);

            return;
        }

        $this->importer->comment($pullRequest, CommentKind::ReviewComment, $payload['comment']);
    }

    /**
     * A check run changed. Fetched fresh, and kept only for a pull request it belongs to.
     *
     * @param  array<string, mixed>  $payload
     */
    private function checkRun(Repository $repository, array $payload): void
    {
        $run = $payload['check_run'];
        $pullRequests = $this->pullRequestsOn($repository, $run['head_sha'], array_column($run['pull_requests'] ?? [], 'number'));

        if ($pullRequests->isEmpty()) {
            return;
        }

        $fresh = $this->sync->fetch($repository, "check-runs/{$run['id']}");

        if ($fresh !== null) {
            $pullRequests->each(fn (PullRequest $pullRequest) => $this->importer->checkRun($pullRequest, $fresh));
        }
    }

    /**
     * A whole suite finished: read its commit's checks again, in case one was missed.
     *
     * @param  array<string, mixed>  $payload
     */
    private function checkSuite(Repository $repository, array $payload, ?string $action): void
    {
        if ($action !== 'completed') {
            return;
        }

        $suite = $payload['check_suite'];

        $this->pullRequestsOn($repository, $suite['head_sha'], array_column($suite['pull_requests'] ?? [], 'number'))
            ->filter(fn (PullRequest $pullRequest): bool => $pullRequest->head_sha === $suite['head_sha'])
            ->each(fn (PullRequest $pullRequest) => $this->sync->checks($pullRequest->setRelation('repository', $repository)));
    }

    /**
     * A commit status was reported.
     *
     * @param  array<string, mixed>  $payload
     */
    private function status(Repository $repository, array $payload): void
    {
        $this->pullRequestsOn($repository, $payload['sha'], [])
            ->each(fn (PullRequest $pullRequest) => $this->importer->status($pullRequest, $payload['sha'], $payload));
    }

    /**
     * The open pull requests a commit's checks belong to: those whose head
     * it is, and any the event itself names.
     *
     * @param  list<int>  $numbers
     * @return Collection<int, PullRequest>
     */
    private function pullRequestsOn(Repository $repository, string $sha, array $numbers): Collection
    {
        return $repository->pullRequests()
            ->where(fn ($query) => $query->where('head_sha', $sha)->orWhereIn('number', $numbers))
            ->get();
    }

    /**
     * A pull request by number, fetched if Donna hasn't seen it yet.
     */
    private function pullRequestNumbered(Repository $repository, int $number): ?PullRequest
    {
        $known = $repository->pullRequests()->where('number', $number)->first();

        if ($known !== null) {
            return $known;
        }

        $fresh = $this->sync->fetch($repository, "pulls/{$number}");

        return $fresh === null ? null : $this->importer->pullRequest($repository, $fresh);
    }

    private function removeComment(Issue|PullRequest $on, CommentKind $kind, string $externalId): void
    {
        Comment::query()
            ->where(['commentable_type' => $on->getMorphClass(), 'commentable_id' => $on->getKey(), 'kind' => $kind, 'external_id' => $externalId])
            ->get()
            ->each(fn (Comment $comment) => $this->importer->remove($comment));
    }

    /**
     * The repo an event is about. One Donna hasn't seen yet is taken in and
     * synced; a fork, or one she can no longer see, is left alone.
     *
     * @param  array<string, mixed>  $payload
     */
    private function repository(Integration $integration, array $payload): ?Repository
    {
        $known = $integration->repositories()->where('external_id', (string) $payload['id'])->first();

        if ($known !== null) {
            return $known->removed_at === null ? $known->setRelation('integration', $integration) : null;
        }

        $repository = $this->importer->repository($integration, $payload);

        if ($repository !== null && $repository->isActive()) {
            SyncRepository::dispatch($repository->id);
        }

        return $repository?->setRelation('integration', $integration);
    }
}
