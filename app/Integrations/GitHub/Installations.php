<?php

namespace App\Integrations\GitHub;

use App\Models\Integration;

/**
 * Which installations of Donna's GitHub App she accepts. The App has to be
 * installable on any account to be installed on an org at all, so anyone
 * could install it: only installations on the accounts named in
 * `donna.github.accounts` are synced. Any other is remembered as ignored,
 * by account name and ID only, and nothing of its repos is ever stored.
 */
class Installations
{
    public const string ALLOWED = 'allowed';

    public const string IGNORED = 'ignored';

    public const string REMOVED = 'removed';

    public function __construct(private Integration $integration) {}

    /**
     * Note an installation, deciding from its account whether it is allowed.
     */
    public function record(int $id, string $account): bool
    {
        $allowed = collect(config('donna.github.accounts'))
            ->contains(fn (string $name): bool => strcasecmp($name, $account) === 0);

        $this->put($id, ['account' => $account, 'status' => $allowed ? self::ALLOWED : self::IGNORED]);

        return $allowed;
    }

    /**
     * Bring the list in line with what GitHub says the App is installed on.
     * A suspended installation can't be read, so it counts as gone until it
     * is unsuspended.
     *
     * @param  iterable<array<string, mixed>>  $installations  As `GET /app/installations` lists them.
     */
    public function reconcile(iterable $installations): void
    {
        foreach ($installations as $installation) {
            if (($installation['suspended_at'] ?? null) !== null) {
                $this->remove((int) $installation['id']);

                continue;
            }

            $this->record((int) $installation['id'], $installation['account']['login']);
        }
    }

    /**
     * The App was uninstalled from the account, or suspended on it.
     */
    public function remove(int $id): void
    {
        $known = $this->all()[(string) $id] ?? null;

        if ($known !== null) {
            $this->put($id, [...$known, 'status' => self::REMOVED]);
        }
    }

    public function isAllowed(int $id): bool
    {
        return ($this->all()[(string) $id]['status'] ?? null) === self::ALLOWED;
    }

    /**
     * The installations Donna syncs, as account names by ID.
     *
     * @return array<int, string>
     */
    public function allowed(): array
    {
        return collect($this->all())
            ->filter(fn (array $installation): bool => $installation['status'] === self::ALLOWED)
            ->map(fn (array $installation): string => $installation['account'])
            ->all();
    }

    /**
     * The installation that covers an account's repos, if Donna accepts one.
     */
    public function forAccount(string $account): ?int
    {
        return collect($this->allowed())
            ->search(fn (string $name): bool => strcasecmp($name, $account) === 0) ?: null;
    }

    /**
     * @return array<string, array{account: string, status: string}>
     */
    public function all(): array
    {
        return $this->integration->settings['installations'] ?? [];
    }

    /**
     * @param  array{account: string, status: string}  $installation
     */
    private function put(int $id, array $installation): void
    {
        // Set by key: unpacking would renumber IDs, which are numeric.
        $installations = $this->all();
        $installations[(string) $id] = $installation;

        $this->integration->update(['settings' => [...$this->integration->settings, 'installations' => $installations]]);
    }
}
