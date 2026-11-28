<?php

namespace App\Integrations\GitHub\Jobs;

use App\Integrations\GitHub\GitHub;
use App\Integrations\GitHub\Importer;
use App\Integrations\GitHub\Installations;
use App\Jobs\EmbedSourceChunks;
use App\Models\Integration;
use App\Models\Repository;
use Illuminate\Bus\Batch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;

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

            if ($jobs === []) {
                $integration->markSynced();

                return;
            }

            // One repo failing doesn't stop the others; whether the pass was clean is decided once they are all done.
            Bus::batch($jobs)
                ->name("GitHub sync, installation {$this->installationId}")
                ->allowFailures()
                ->finally(function (Batch $batch): void {
                    if (! $batch->hasFailures()) {
                        Integration::github()?->markSynced();
                    }

                    EmbedSourceChunks::dispatch();
                })
                ->dispatch();
        });
    }

    protected function failureLabel(): string
    {
        return 'Listing the repos failed';
    }
}
