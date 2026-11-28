<?php

namespace App\Integrations\GitHub;

use App\Code\SourceIndexer;
use App\Enums\CheckStatus;
use App\Enums\CommentKind;
use App\Enums\IssueState;
use App\Enums\MilestoneState;
use App\Enums\PullRequestState;
use App\Models\Check;
use App\Models\Comment;
use App\Models\Integration;
use App\Models\Issue;
use App\Models\Milestone;
use App\Models\PullRequest;
use App\Models\Repository;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Turns GitHub's payloads into Donna's rows. The same payload shapes come
 * from the REST API and from webhooks, so both go through here, and nothing
 * outside this folder ever sees one.
 *
 * GitHub doesn't promise the order webhooks arrive in. A payload older than
 * what is already stored changes nothing, so a late "opened" can't undo a
 * newer "closed". And something marked removed stays removed whatever a
 * webhook says afterwards: a late "labeled" must not bring a deleted issue
 * back. Only what GitHub's API lists right now (`current`) can do that.
 */
class Importer
{
    public function __construct(private SourceIndexer $indexer) {}

    /**
     * A repo. Forks are someone else's code and are skipped.
     *
     * @param  array<string, mixed>  $payload
     */
    public function repository(Integration $integration, array $payload): ?Repository
    {
        if ($payload['fork'] ?? false) {
            return null;
        }

        $repository = Repository::query()->firstOrNew([
            'integration_id' => $integration->id,
            'external_id' => (string) $payload['id'],
        ]);

        $archived = (bool) ($payload['archived'] ?? false);

        $repository->fill([
            'owner' => $payload['owner']['login'],
            'name' => $payload['name'],
            'url' => $payload['html_url'],
            'default_branch' => $payload['default_branch'] ?? $repository->default_branch,
            'description' => $payload['description'] ?? null,
            'private' => (bool) ($payload['private'] ?? false),
            'pushed_at' => $this->time($payload['pushed_at'] ?? null) ?? $repository->pushed_at,
            'archived_at' => $archived ? ($repository->archived_at ?? now()) : null,
            // Seen again: whatever took it out of reach is over.
            'removed_at' => null,
        ])->save();

        return $repository;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  bool  $current  The payload is what GitHub's API lists now, not a webhook that may have arrived late.
     */
    public function milestone(Repository $repository, array $payload, bool $current = false): Milestone
    {
        $milestone = Milestone::query()->firstOrNew(['repository_id' => $repository->id, 'number' => $payload['number']]);

        if ($this->isOlder($milestone, $payload) || $this->staysRemoved($milestone, $current)) {
            return $milestone;
        }

        $milestone->fill([
            'external_id' => (string) $payload['id'],
            'title' => $payload['title'],
            'description' => $payload['description'] ?? null,
            'state' => MilestoneState::from($payload['state']),
            'due_on' => $this->time($payload['due_on'] ?? null),
            'url' => $payload['html_url'] ?? null,
            'closed_at' => $this->time($payload['closed_at'] ?? null),
            'removed_at' => null,
            'external_updated_at' => $this->time($payload['updated_at'] ?? null),
        ])->save();

        return $milestone;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  bool  $current  The payload is what GitHub's API lists now, not a webhook that may have arrived late.
     */
    public function issue(Repository $repository, array $payload, bool $current = false): Issue
    {
        // Found by GitHub's own ID first, so an issue moved between two synced repos keeps its row.
        $issue = Issue::query()->where('external_id', (string) $payload['id'])->whereIn('repository_id', $repository->integration->repositories()->select('id'))->first()
            ?? Issue::query()->firstOrNew(['repository_id' => $repository->id, 'number' => $payload['number']]);

        if ($this->isOlder($issue, $payload) || $this->staysRemoved($issue, $current)) {
            return $issue;
        }

        $issue->fill([
            'repository_id' => $repository->id,
            'external_id' => (string) $payload['id'],
            'number' => $payload['number'],
            'title' => $payload['title'],
            'body' => $payload['body'] ?? null,
            'state' => IssueState::from($payload['state']),
            'author' => $payload['user']['login'] ?? null,
            'assignees' => array_column($payload['assignees'] ?? [], 'login'),
            'labels' => array_values(array_filter(array_map(fn (array|string $label): ?string => is_array($label) ? ($label['name'] ?? null) : $label, $payload['labels'] ?? []))),
            'milestone_id' => isset($payload['milestone']) ? $this->milestone($repository, $payload['milestone'], $current)->id : null,
            'url' => $payload['html_url'] ?? null,
            'opened_at' => $this->time($payload['created_at'] ?? null),
            'closed_at' => $this->time($payload['closed_at'] ?? null),
            'removed_at' => null,
            'external_updated_at' => $this->time($payload['updated_at'] ?? null),
        ]);

        $this->saveAndIndex($issue, ['title', 'body', 'removed_at', 'repository_id', 'number']);

        return $issue;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function pullRequest(Repository $repository, array $payload): PullRequest
    {
        $pullRequest = PullRequest::query()->firstOrNew(['repository_id' => $repository->id, 'number' => $payload['number']]);

        if ($this->isOlder($pullRequest, $payload)) {
            return $pullRequest;
        }

        $merged = isset($payload['merged_at']) || ($payload['merged'] ?? false);

        $pullRequest->fill([
            'external_id' => (string) $payload['id'],
            'title' => $payload['title'],
            'body' => $payload['body'] ?? null,
            'state' => match (true) {
                $merged => PullRequestState::Merged,
                $payload['state'] === 'closed' => PullRequestState::Closed,
                default => PullRequestState::Open,
            },
            'draft' => (bool) ($payload['draft'] ?? false),
            'author' => $payload['user']['login'] ?? null,
            'head_branch' => $payload['head']['ref'] ?? null,
            'head_sha' => $payload['head']['sha'] ?? null,
            'base_branch' => $payload['base']['ref'] ?? null,
            'assignees' => array_column($payload['assignees'] ?? [], 'login'),
            'milestone_id' => isset($payload['milestone']) ? $this->milestone($repository, $payload['milestone'])->id : null,
            'url' => $payload['html_url'] ?? null,
            'opened_at' => $this->time($payload['created_at'] ?? null),
            'closed_at' => $this->time($payload['closed_at'] ?? null),
            'merged_at' => $this->time($payload['merged_at'] ?? null),
            'external_updated_at' => $this->time($payload['updated_at'] ?? null),
        ]);

        $this->saveAndIndex($pullRequest, ['title', 'body']);

        return $pullRequest;
    }

    /**
     * A conversation comment or a comment on a line of the diff.
     *
     * @param  array<string, mixed>  $payload
     * @param  bool  $current  The payload is what GitHub's API lists now, not a webhook that may have arrived late.
     */
    public function comment(Issue|PullRequest $on, CommentKind $kind, array $payload, bool $current = false): Comment
    {
        $comment = $this->commentRow($on, $kind, (string) $payload['id']);

        if ($this->isOlder($comment, $payload) || $this->staysRemoved($comment, $current)) {
            return $comment;
        }

        $comment->fill([
            'author' => $payload['user']['login'] ?? null,
            'body' => $payload['body'] ?? null,
            'path' => $payload['path'] ?? null,
            'line' => $payload['line'] ?? $payload['original_line'] ?? null,
            'url' => $payload['html_url'] ?? null,
            'posted_at' => $this->time($payload['created_at'] ?? null),
            'removed_at' => null,
            'external_updated_at' => $this->time($payload['updated_at'] ?? null),
        ]);

        $this->saveAndIndex($comment, ['body', 'removed_at']);

        return $comment;
    }

    /**
     * A review's own summary. One with nothing written in it (a bare
     * approval) has no text to keep, so it isn't.
     *
     * @param  array<string, mixed>  $payload
     */
    public function review(PullRequest $pullRequest, array $payload): ?Comment
    {
        $comment = $this->commentRow($pullRequest, CommentKind::Review, (string) $payload['id']);

        if (blank($payload['body'] ?? null) || ($payload['state'] ?? null) === 'PENDING') {
            if ($comment->exists) {
                $this->remove($comment);
            }

            return null;
        }

        $comment->fill([
            'author' => $payload['user']['login'] ?? null,
            'body' => $payload['body'],
            'url' => $payload['html_url'] ?? null,
            'posted_at' => $this->time($payload['submitted_at'] ?? null),
            'removed_at' => null,
            'external_updated_at' => $this->time($payload['submitted_at'] ?? null),
        ]);

        $this->saveAndIndex($comment, ['body', 'removed_at']);

        return $comment;
    }

    /**
     * One check run on one commit of a pull request. A run that has
     * finished is never moved back to running by a late event.
     *
     * @param  array<string, mixed>  $payload
     */
    public function checkRun(PullRequest $pullRequest, array $payload): Check
    {
        $check = Check::query()->firstOrNew(['pull_request_id' => $pullRequest->id, 'external_id' => "run:{$payload['id']}"]);
        $status = CheckStatus::tryFrom($payload['status']) ?? CheckStatus::Queued;

        if ($check->exists && $check->status === CheckStatus::Completed && $status !== CheckStatus::Completed) {
            return $check;
        }

        $check->fill([
            'sha' => $payload['head_sha'],
            'name' => $payload['name'],
            'status' => $status,
            'conclusion' => $payload['conclusion'] ?? null,
            'url' => $payload['html_url'] ?? $payload['details_url'] ?? null,
            'started_at' => $this->time($payload['started_at'] ?? null),
            'completed_at' => $this->time($payload['completed_at'] ?? null),
        ])->save();

        return $check;
    }

    /**
     * One commit status. Each report is its own row; the newest report for
     * a name is the one that counts.
     *
     * @param  array<string, mixed>  $payload
     */
    public function status(PullRequest $pullRequest, string $sha, array $payload): Check
    {
        $pending = $payload['state'] === 'pending';

        return Check::query()->updateOrCreate(
            ['pull_request_id' => $pullRequest->id, 'external_id' => "status:{$payload['id']}"],
            [
                'sha' => $sha,
                'name' => $payload['context'] ?? 'status',
                'status' => $pending ? CheckStatus::InProgress : CheckStatus::Completed,
                'conclusion' => $pending ? null : $payload['state'],
                'url' => $payload['target_url'] ?? null,
                'started_at' => $this->time($payload['created_at'] ?? null),
                'completed_at' => $pending ? null : $this->time($payload['updated_at'] ?? $payload['created_at'] ?? null),
            ],
        );
    }

    /**
     * Set which issues a pull request closes, as GitHub reports them.
     *
     * @param  list<array{repository: string, number: int}>  $references  Each issue's "owner/name" and number.
     */
    public function closes(PullRequest $pullRequest, array $references): void
    {
        $issueIds = collect($references)->map(function (array $reference) use ($pullRequest): ?int {
            [$owner, $name] = explode('/', $reference['repository'], 2);

            return Issue::query()
                ->where('number', $reference['number'])
                ->whereIn('repository_id', Repository::query()
                    ->where('integration_id', $pullRequest->repository->integration_id)
                    ->whereRaw('lower(owner) = ? and lower(name) = ?', [mb_strtolower($owner), mb_strtolower($name)])
                    ->select('id'))
                ->value('id');
        })->filter()->all();

        // Synced on the bare link, so a link to an issue since removed is replaced, not doubled.
        $pullRequest->belongsToMany(Issue::class)->sync($issueIds);
    }

    /**
     * Something was deleted on GitHub, or moved where Donna can't follow.
     * It is marked, not deleted, and its chunks go, so it leaves search and
     * the lists and she stops citing it.
     */
    public function remove(Issue|Comment|Milestone $row): void
    {
        if ($row->removed_at === null) {
            $row->update(['removed_at' => now()]);
        }

        // What was in a deleted milestone is in none.
        if ($row instanceof Milestone) {
            Issue::query()->where('milestone_id', $row->id)->update(['milestone_id' => null]);
            PullRequest::query()->where('milestone_id', $row->id)->update(['milestone_id' => null]);

            return;
        }

        $this->indexer->forget($row);

        if ($row instanceof Issue) {
            Comment::query()->where(['commentable_type' => 'issue', 'commentable_id' => $row->id])->get()
                ->each(fn (Comment $comment) => $this->indexer->forget($comment));
        }
    }

    /**
     * An issue moved to another repo. If Donna syncs that repo the issue
     * moves with it, comments and all; if not, it is gone as far as she knows.
     *
     * @param  array<string, mixed>  $newIssue  The issue as it is in its new repo.
     */
    public function transfer(Issue $issue, ?Repository $destination, array $newIssue): void
    {
        if ($destination === null || ! $destination->isActive()) {
            $this->remove($issue);

            return;
        }

        // Whatever already holds that number there is this same issue, synced from the other side.
        Issue::query()->where(['repository_id' => $destination->id, 'number' => $newIssue['number']])->whereKeyNot($issue->id)->get()
            ->each(function (Issue $duplicate): void {
                $this->remove($duplicate);
                $duplicate->delete();
            });

        $issue->forceFill([
            'repository_id' => $destination->id,
            'number' => $newIssue['number'],
            'external_id' => (string) $newIssue['id'],
            'external_updated_at' => null,
        ])->save();

        $issue = $this->issue($destination, $newIssue, current: true);

        // Its chunks name the repo and number it had; rebuild them and its comments' where it is now.
        $this->indexer->sync($issue);

        Comment::query()->where(['commentable_type' => 'issue', 'commentable_id' => $issue->id])->whereNull('removed_at')->get()
            ->each(fn (Comment $comment) => $this->indexer->sync($comment->setRelation('commentable', $issue)));
    }

    /**
     * The row for a comment, new or already stored.
     */
    private function commentRow(Issue|PullRequest $on, CommentKind $kind, string $externalId): Comment
    {
        return Comment::query()->firstOrNew([
            'commentable_type' => $on->getMorphClass(),
            'commentable_id' => $on->getKey(),
            'kind' => $kind,
            'external_id' => $externalId,
        ]);
    }

    /**
     * Save, and bring the chunks up to date when the text that is searched changed.
     *
     * @param  list<string>  $searched  The attributes whose change means re-chunking.
     */
    private function saveAndIndex(Issue|PullRequest|Comment $row, array $searched): void
    {
        $changed = ! $row->exists || $row->isDirty($searched);

        $row->save();

        if ($changed) {
            $this->indexer->sync($row);
        }
    }

    /**
     * Whether a row marked removed must stay that way: always, unless the
     * payload is what GitHub's API lists now. A webhook can arrive after
     * the deletion it predates, and a deletion never changes `updated_at`.
     */
    private function staysRemoved(Model $row, bool $current): bool
    {
        return $row->exists && $row->getAttribute('removed_at') !== null && ! $current;
    }

    /**
     * Whether a payload is older than what is stored, and so must not be applied.
     *
     * @param  array<string, mixed>  $payload
     */
    private function isOlder(Model $row, array $payload): bool
    {
        $incoming = $this->time($payload['updated_at'] ?? null);
        $stored = $row->getAttribute('external_updated_at');

        return $row->exists && $stored !== null && $incoming !== null && $incoming->lessThan($stored);
    }

    /**
     * GitHub writes moments as ISO 8601 text, except in push events, where
     * some are Unix timestamps.
     */
    private function time(string|int|null $value): ?CarbonImmutable
    {
        return match (true) {
            $value === null, $value === '' => null,
            is_int($value) || ctype_digit($value) => CarbonImmutable::createFromTimestampUTC((int) $value),
            default => CarbonImmutable::parse($value)->utc(),
        };
    }
}
