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
     *
     * @param  array<string, string>|null  $permissions  What GitHub says the installation may do ("issues" => "write"). Null keeps what was known.
     */
    public function record(int $id, string $account, ?array $permissions = null): bool
    {
        $allowed = collect(config('donna.github.accounts'))
            ->contains(fn (string $name): bool => strcasecmp($name, $account) === 0);

        $known = $this->all()[(string) $id]['permissions'] ?? null;

        // A cached token keeps the permissions it was made with: a change means a new one is needed.
        if ($permissions !== null && $permissions != $known) {
            resolve(Tokens::class)->forget($id);
        }

        $this->put($id, array_filter([
            'account' => $account,
            'status' => $allowed ? self::ALLOWED : self::IGNORED,
            // An installation Donna ignores has nothing of it kept beyond its name.
            'permissions' => $allowed ? ($permissions ?? $known) : null,
        ], fn (mixed $value): bool => $value !== null));

        return $allowed;
    }

    /**
     * Whether GitHub has let this installation write issues, comments and
     * labels. Changing the App's permissions isn't enough: each account's
     * owner has to accept the change, and until they do the installation
     * stays read-only.
     */
    public function canWrite(int $id): bool
    {
        return ($this->all()[(string) $id]['permissions']['issues'] ?? null) === 'write';
    }

    /**
     * Bring the list in line with what GitHub says the App is installed on.
     * A suspended installation can't be read, and one GitHub no longer
     * lists is gone (its own webhook may never have arrived): both count as
     * removed, and their repos go out of reach with them.
     *
     * @param  iterable<array<string, mixed>>  $installations  As `GET /app/installations` lists them.
     */
    public function reconcile(iterable $installations): void
    {
        $listed = [];

        foreach ($installations as $installation) {
            if (($installation['suspended_at'] ?? null) !== null) {
                continue;
            }

            $listed[] = (int) $installation['id'];

            $this->record((int) $installation['id'], $installation['account']['login'], $installation['permissions'] ?? null);
        }

        foreach (array_keys($this->allowed()) as $id) {
            if (! in_array($id, $listed, true)) {
                $this->remove($id);
            }
        }
    }

    /**
     * The App was uninstalled from the account, or suspended on it. Unless
     * another installation still covers that account, its repos are out of
     * Donna's reach: marked, not deleted, so they leave her lists.
     */
    public function remove(int $id): void
    {
        $known = $this->all()[(string) $id] ?? null;

        if ($known === null) {
            return;
        }

        $this->put($id, [...$known, 'status' => self::REMOVED]);

        if ($this->forAccount($known['account']) === null) {
            $this->integration->repositories()
                ->whereRaw('lower(owner) = ?', [mb_strtolower($known['account'])])
                ->whereNull('removed_at')
                ->update(['removed_at' => now()]);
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
        // The newest, should an account ever have two: the older one is the one that was replaced.
        return collect($this->allowed())
            ->filter(fn (string $name): bool => strcasecmp($name, $account) === 0)
            ->keys()
            ->max();
    }

    /**
     * @return array<string, array{account: string, status: string, permissions?: array<string, string>}>
     */
    public function all(): array
    {
        return $this->integration->settings['installations'] ?? [];
    }

    /**
     * @param  array{account: string, status: string, permissions?: array<string, string>}  $installation
     */
    private function put(int $id, array $installation): void
    {
        // Set by key: unpacking would renumber IDs, which are numeric.
        $this->integration->changeSettings(function (array $settings) use ($id, $installation): array {
            $settings['installations'][(string) $id] = $installation;

            return $settings;
        });
    }
}
