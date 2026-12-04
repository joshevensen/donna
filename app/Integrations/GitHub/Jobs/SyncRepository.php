<?php

namespace App\Integrations\GitHub\Jobs;

use App\Integrations\GitHub\RepositorySync;
use App\Jobs\EmbedSourceChunks;
use App\Models\Repository;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Syncs one repo: everything, or what changed since a moment.
 */
class SyncRepository implements ShouldQueue
{
    use Queueable, SyncsGitHub;

    /**
     * @param  string|null  $since  ISO 8601; null reads the whole repo.
     */
    public function __construct(public int $repositoryId, public ?string $since = null) {}

    /**
     * A webhook and the catch-up must not sync the same repo at once.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("github-repository:{$this->repositoryId}"))->releaseAfter(30)->expireAfter($this->timeout + 30)];
    }

    public function handle(RepositorySync $sync): void
    {
        $repository = Repository::query()->with('integration')->find($this->repositoryId);

        if ($repository === null || ! $repository->isActive()) {
            $this->healthy();

            return;
        }

        $this->mindingTheLimit(function () use ($sync, $repository): void {
            $sync->sync($repository, $this->since === null ? null : CarbonImmutable::parse($this->since));

            $this->healthy();

            // One embedding run covers however many repos have just been read.
            EmbedSourceChunks::dispatch();

            // Her copy of its code: on the first sync, and at every hourly catch-up.
            RefreshWorkingCopy::dispatch($repository->id);
        });
    }

    protected function failureKey(): string
    {
        return "repository:{$this->repositoryId}";
    }

    protected function failureLabel(): string
    {
        $name = Repository::query()->find($this->repositoryId)?->fullName() ?? 'a repo';

        return "Syncing {$name} failed";
    }
}
