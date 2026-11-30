<?php

namespace App\Integrations\GitHub\Writes;

use App\Integrations\GitHub\GitHub;
use App\Integrations\GitHub\Installations;
use App\Models\Integration;
use App\Models\Repository;

/**
 * Whether Donna can write to a repo on GitHub right now, and if not, why,
 * in words Josh can act on. Asked before anything is proposed, and again
 * before an approved action runs.
 *
 * Writes only reach repos she syncs, on the accounts Josh named, through an
 * installation GitHub has let write. Changing the App's permissions is not
 * enough for that last part: each account's owner has to accept the change.
 */
class Access
{
    public function __construct(private GitHub $github) {}

    /**
     * Why Donna can't write to this repo, or null when she can.
     */
    public function refusal(Repository $repository): ?string
    {
        if (! $repository->isActive()) {
            return "{$repository->displayName()} is archived or no longer one I can see, so I can't write to it.";
        }

        $integration = Integration::query()->find($repository->integration_id);
        $named = collect(config('donna.github.accounts'))->contains(fn (string $account): bool => strcasecmp($account, $repository->owner) === 0);

        if ($integration === null || ! $named) {
            return "{$repository->owner} isn't one of the accounts I work in.";
        }

        $installations = new Installations($integration);
        $installationId = $installations->forAccount($repository->owner);

        if ($installationId === null) {
            return "Donna's GitHub App isn't installed on {$repository->owner} any more.";
        }

        if ($installations->canWrite($installationId)) {
            return null;
        }

        // What is stored is as of the last hourly catch-up. Josh may have accepted the
        // permissions a minute ago, so GitHub is asked once before saying no.
        $now = rescue(fn (): array => $this->github->installation($installationId), report: false);

        if (is_array($now) && isset($now['account']['login'])) {
            $installations->record($installationId, $now['account']['login'], $now['permissions'] ?? null);
        }

        return $installations->canWrite($installationId) ? null : $this->notAllowed($repository->owner);
    }

    /**
     * What to say when GitHub hasn't let the App write on an account.
     */
    public function notAllowed(string $account): string
    {
        return "GitHub hasn't given Donna's App write access on {$account} yet. Accept its new permissions there "
            .'(the email GitHub sent, or Settings → Applications → Installed GitHub Apps → the App → Review request), then ask me again.';
    }

    /**
     * The installation to write through. Only called once `refusal()` has said there is one.
     */
    public function installation(Repository $repository): int
    {
        return (new Installations(Integration::query()->findOrFail($repository->integration_id)))->forAccount($repository->owner);
    }
}
