<?php

namespace App\Console\Commands;

use App\Integrations\GitHub\GitHub;
use App\Integrations\GitHub\Installations;
use App\Integrations\GitHub\Jobs\SyncInstallation;
use App\Models\Document;
use App\Models\Integration;
use App\Models\Issue;
use App\Models\PullRequest;
use App\Models\Repository;
use App\Models\SourceChunk;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\File;
use Throwable;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;
use function Laravel\Prompts\textarea;

#[Signature('donna:github
    {--sync : Read every repo again from GitHub, in full}
    {--status : Show what is connected and how the sync is doing}
    {--key= : Path to the App\'s private key file, instead of pasting it}')]
#[Description('Connect Donna to her GitHub App: store its ID, private key and webhook secret, encrypted. Run on the server.')]
class DonnaGitHub extends Command
{
    public function handle(GitHub $github): int
    {
        if ($this->option('status')) {
            return $this->status($github);
        }

        if ($this->option('sync')) {
            return $this->sync($github);
        }

        return $this->connect($github);
    }

    /**
     * Ask for the three secrets, check them with GitHub, and store them.
     * They are typed or pasted here so they never pass through the chat, a
     * log, or the server's environment file.
     */
    private function connect(GitHub $github): int
    {
        $appId = text(
            label: 'App ID',
            hint: 'The number on the App\'s settings page, under "About".',
            required: true,
            validate: fn (string $value): ?string => ctype_digit(trim($value)) ? null : 'The App ID is a number.',
        );

        $privateKey = $this->privateKey();

        if ($privateKey === null) {
            return self::FAILURE;
        }

        $secret = password(
            label: 'Webhook secret',
            hint: 'The same secret you typed into the App\'s "Webhook secret" field.',
            required: true,
        );

        // Nothing is saved until GitHub has accepted the ID and key.
        try {
            $app = $github->app(trim($appId), $privateKey);
        } catch (Throwable $exception) {
            $this->components->error($exception instanceof RequestException && $exception->response->status() === 401
                ? 'GitHub didn\'t accept that App ID and private key. Nothing was saved.'
                : 'Couldn\'t check the App with GitHub ('.class_basename($exception).'). Nothing was saved.');

            return self::FAILURE;
        }

        $integration = Integration::query()->firstOrCreate(['service' => Integration::GITHUB]);

        $integration->storeCredential('app_id', trim($appId));
        $integration->storeCredential('private_key', $privateKey);
        $integration->storeCredential('webhook_secret', trim($secret));

        $this->components->info('Connected to the GitHub App "'.($app['name'] ?? $app['slug'] ?? 'unknown').'". Its ID, key and secret are stored encrypted.');

        return $this->sync($github);
    }

    /**
     * The private key, from the file given or pasted in.
     */
    private function privateKey(): ?string
    {
        $path = $this->option('key');

        if ($path !== null && ! File::isFile($path)) {
            $this->components->error("There is no file at {$path}.");

            return null;
        }

        $key = $path !== null ? File::get($path) : textarea(
            label: 'Private key',
            hint: 'Paste the whole .pem file, from -----BEGIN to -----END, then press Ctrl+D.',
            required: true,
        );

        $key = trim(str_replace("\r\n", "\n", $key))."\n";

        if (openssl_pkey_get_private($key) === false) {
            $this->components->error('That isn\'t a private key GitHub issued: it should start with -----BEGIN RSA PRIVATE KEY-----. Nothing was saved.');

            return null;
        }

        return $key;
    }

    /**
     * Find the accounts the App is installed on and start reading the ones Donna accepts.
     */
    private function sync(GitHub $github): int
    {
        $integration = Integration::github();

        if ($integration === null) {
            $this->components->error('GitHub isn\'t connected yet. Run `php artisan donna:github` first.');

            return self::FAILURE;
        }

        $installations = new Installations($integration);

        $installations->reconcile($github->installations());

        $allowed = $installations->allowed();

        foreach ($installations->all() as $installation) {
            $this->line("  {$installation['account']}: ".match ($installation['status']) {
                Installations::ALLOWED => 'syncing',
                Installations::IGNORED => 'ignored (not one of '.implode(', ', config('donna.github.accounts')).')',
                default => 'no longer installed',
            });
        }

        if ($allowed === []) {
            $this->components->warn('The App isn\'t installed on '.implode(' or ', config('donna.github.accounts')).' yet. Install it there; the first sync starts by itself when you do.');

            return self::SUCCESS;
        }

        foreach (array_keys($allowed) as $installationId) {
            SyncInstallation::dispatch($installationId, full: true);
        }

        $this->components->info('Reading '.implode(' and ', $allowed).' in the background. `php artisan donna:github --status` shows how far it has got.');

        return self::SUCCESS;
    }

    /**
     * What is connected, what has been read, and whether anything is wrong.
     */
    private function status(GitHub $github): int
    {
        $integration = Integration::github();

        if ($integration === null) {
            $this->components->warn('GitHub isn\'t connected. Run `php artisan donna:github`.');

            return self::SUCCESS;
        }

        $this->components->twoColumnDetail('Status', $integration->status->value);
        $this->components->twoColumnDetail('Last clean sync', $integration->last_synced_at?->timezone(config('donna.timezone'))->format('M j, g:i A') ?? 'not yet');

        if ($integration->last_error !== null) {
            $this->components->twoColumnDetail('Last error', $integration->last_error_at?->timezone(config('donna.timezone'))->format('M j, g:i A').': '.$integration->last_error);
        }

        $installations = new Installations($integration);

        // What each installation may do is asked of GitHub now, so this never shows an hour-old answer.
        if (rescue(fn () => $installations->reconcile($github->installations()) ?? true, false, report: false) === false) {
            $this->components->warn('Couldn\'t reach GitHub just now: what follows is as of the last sync.');
        }

        foreach ($installations->all() as $id => $installation) {
            $this->components->twoColumnDetail("Installed on {$installation['account']}", $installation['status']
                .($installation['status'] !== Installations::ALLOWED ? '' : ($installations->canWrite((int) $id)
                    ? ', can write (issues, comments, labels)'
                    : ', read-only: the new permissions haven\'t been accepted there yet')));
        }

        $this->components->twoColumnDetail('Repos', Repository::query()->active()->count().' ('.Repository::query()->active()->whereNull('synced_at')->count().' not read yet)');
        $this->components->twoColumnDetail('Issues', (string) Issue::query()->present()->count());
        $this->components->twoColumnDetail('Pull requests', (string) PullRequest::query()->count());
        $this->components->twoColumnDetail('Docs', (string) Document::query()->present()->count());
        $this->components->twoColumnDetail('Searchable pieces', SourceChunk::query()->count().' ('.SourceChunk::query()->whereNull('embedding')->count().' waiting to be embedded)');

        return self::SUCCESS;
    }
}
