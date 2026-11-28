<?php

namespace App\Integrations\GitHub\Jobs;

use App\Enums\CommentKind;
use App\Integrations\GitHub\Importer;
use App\Integrations\GitHub\RepositorySync;
use App\Models\Comment;
use App\Models\Issue;
use App\Models\PullRequest;
use App\Models\Repository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Finds what was deleted on GitHub while a webhook was missed. A deletion
 * doesn't show up as an update, so the hourly catch-up can't see one: once a
 * week this lists every issue number and comment ID GitHub still has for a
 * repo, and anything Donna holds beyond that is marked removed.
 *
 * With no repo it starts one of itself for each repo.
 */
class SweepDeletions implements ShouldQueue
{
    use Queueable, SyncsGitHub;

    public function __construct(public ?int $repositoryId = null) {}

    public function handle(RepositorySync $sync, Importer $importer): void
    {
        if ($this->repositoryId === null) {
            Repository::query()->active()->pluck('id')->each(fn (int $id) => self::dispatch($id));

            return;
        }

        $repository = Repository::query()->with('integration')->find($this->repositoryId);

        if ($repository === null || ! $repository->isActive()) {
            return;
        }

        $this->mindingTheLimit(function () use ($sync, $importer, $repository): void {
            // The whole listing has to arrive before anything is judged missing from it.
            $there = $sync->inventory($repository);

            $repository->issues()->present()->whereNotIn('number', $there['issues'])->get()
                ->each(fn (Issue $issue) => $importer->remove($issue));

            $this->sweepComments($importer, $repository, CommentKind::Conversation, $there['comments']);
            $this->sweepComments($importer, $repository, CommentKind::ReviewComment, $there['review_comments']);
        });
    }

    /**
     * @param  list<string>  $there  The IDs GitHub still has.
     */
    private function sweepComments(Importer $importer, Repository $repository, CommentKind $kind, array $there): void
    {
        Comment::query()
            ->where('kind', $kind)
            ->whereNull('removed_at')
            ->whereNotIn('external_id', $there)
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query->where('commentable_type', (new Issue)->getMorphClass())->whereIn('commentable_id', $repository->issues()->select('id')))
                ->orWhere(fn ($query) => $query->where('commentable_type', (new PullRequest)->getMorphClass())->whereIn('commentable_id', $repository->pullRequests()->select('id'))))
            ->get()
            ->each(fn (Comment $comment) => $importer->remove($comment));
    }

    protected function failureLabel(): string
    {
        return 'The weekly check for deletions failed';
    }

    /**
     * Filed under its repo, so that repo's next clean sync clears it: a week is too long to say "failing".
     */
    protected function failureKey(): string
    {
        return $this->repositoryId === null ? 'sweep' : "repository:{$this->repositoryId}";
    }
}
