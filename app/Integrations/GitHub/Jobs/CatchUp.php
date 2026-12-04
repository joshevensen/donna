<?php

namespace App\Integrations\GitHub\Jobs;

use App\Actions\Actions;
use App\Integrations\GitHub\GitHub;
use App\Integrations\GitHub\Installations;
use App\Integrations\GitHub\WorkingCopies;
use App\Models\Integration;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * The safety net under the webhooks. Every hour it asks GitHub for anything
 * that changed since each repo's last sync, so a webhook that was missed or
 * turned away costs at most an hour. GitHub doesn't redeliver on its own.
 */
class CatchUp implements ShouldQueue
{
    use Queueable, SyncsGitHub;

    public function handle(GitHub $github, Actions $actions, WorkingCopies $copies): void
    {
        // An action cut off partway is closed as "unknown", never sent again. Done first,
        // and whether or not GitHub is connected: not every action is a GitHub one.
        $actions->settle();

        $integration = Integration::github();

        if ($integration === null) {
            return;
        }

        $installations = new Installations($integration);

        // An installation whose own webhook never arrived is found here.
        $installations->reconcile($github->installations());

        $this->healthy();

        // A repository taken out of reach in bulk leaves no event behind: its copy goes here.
        $copies->prune();

        foreach (array_keys($installations->allowed()) as $installationId) {
            SyncInstallation::dispatch($installationId);
        }
    }

    protected function failureKey(): string
    {
        return 'catch-up';
    }

    protected function failureLabel(): string
    {
        return 'The hourly catch-up failed';
    }
}
