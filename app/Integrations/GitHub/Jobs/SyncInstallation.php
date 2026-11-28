<?php

namespace App\Integrations\GitHub\Jobs;

use App\Integrations\GitHub\GitHub;
use App\Integrations\GitHub\Importer;
use App\Integrations\GitHub\Installations;
use App\Models\Integration;
use App\Models\Repository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Lists the repos one installation can see and syncs each of them. With
 * `full` it reads everything (the backfill); otherwise only what changed
 * since each repo's last sync (the hourly catch-up). A repo that is new is
 * picked up here; one that is archived, or no longer listed, is marked and
 * leaves Donna's lists.
 */
class SyncInstallation implements ShouldQueue
{
    use Queueable, SyncsGitHub;

    public function __construct(public int $installationId, public bool $full = false) {}

    public function handle(GitHub $github, Importer $importer): void
    {
        $integration = Integration::github();

        if ($integration === null) {
            return;
        }

        $installations = new Installations($integration);

        // Anyone can install a public App: only the accounts Josh named are ever read.
        if (! $installations->isAllowed($this->installationId)) {
            return;
        }

        $this->mindingTheLimit(function () use ($github, $importer, $integration, $installations): void {
            $seen = [];
            $jobs = [];
            $overlap = config('donna.github.catch_up_overlap_minutes');

            foreach ($github->list($this->installationId, '/installation/repositories', key: 'repositories') as $payload) {
                $repository = $importer->repository($integration, $payload);

                if ($repository === null) {
                    continue;
                }

                $seen[] = $repository->id;

                if ($repository->isActive()) {
                    $since = $this->full ? null : $repository->synced_at?->subMinutes($overlap)->toIso8601ZuluString();

                    $jobs[] = new SyncRepository($repository->id, $since);
                }
            }

            // What the installation no longer lists is out of Donna's reach: deleted, or taken out of the App.
            Repository::query()
                ->where('integration_id', $integration->id)
                ->whereRaw('lower(owner) = ?', [mb_strtolower($installations->allowed()[$this->installationId])])
                ->whereKeyNot($seen)
                ->whereNull('removed_at')
                ->update(['removed_at' => now()]);

            // A repo that is no longer synced has nothing left to fail at.
            $integration->repositories()->where(fn ($query) => $query->whereNotNull('removed_at')->orWhereNotNull('archived_at'))->pluck('id')
                ->each(fn (int $id) => $integration->markHealthy("repository:{$id}"));

            $this->healthy();

            // Each repo in a job of its own: one failing doesn't stop the others, and answers for itself.
            foreach ($jobs as $job) {
                dispatch($job);
            }
        });
    }

    protected function failureKey(): string
    {
        return "installation:{$this->installationId}";
    }

    protected function failureLabel(): string
    {
        return 'Listing the repos failed';
    }
}
