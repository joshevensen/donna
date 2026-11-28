<?php

namespace App\Integrations\GitHub\Jobs;

use App\Integrations\GitHub\RepositorySync;
use App\Models\Repository;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Syncs one repo: everything, or what changed since a moment.
 */
class SyncRepository implements ShouldQueue
{
    use Batchable, Queueable, SyncsGitHub;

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
            return;
        }

        $this->mindingTheLimit(fn () => $sync->sync($repository, $this->since === null ? null : CarbonImmutable::parse($this->since)));
    }

    protected function failureLabel(): string
    {
        $name = Repository::query()->find($this->repositoryId)?->fullName() ?? 'a repo';

        return "Syncing {$name} failed";
    }
}
