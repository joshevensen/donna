<?php

use App\Integrations\GitHub\Jobs\SyncInstallation;
use App\Models\Credential;
use App\Models\Integration;
use Database\Factories\IntegrationFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Fakes\FakeGitHub;

// Story: the instructions walk Josh through creating the App, then one command stores its ID, key and secret.
it('checks the App with GitHub, stores its three secrets encrypted, and starts reading the accounts it accepts', function () {
    Queue::fake();
    $github = fakeGitHub();
    $key = IntegrationFactory::privateKey();

    $this->artisan('donna:github')
        ->expectsQuestion('App ID', '424242')
        ->expectsQuestion('Private key', $key)
        ->expectsQuestion('Webhook secret', 'webhook-secret')
        ->expectsOutputToContain('Connected to the GitHub App "Donna for Josh"')
        ->expectsOutputToContain('joshevensen: syncing')
        ->assertSuccessful();

    $integration = Integration::github();

    expect($integration->credential('app_id'))->toBe('424242')
        ->and($integration->credential('private_key'))->toBe($key)
        ->and($integration->credential('webhook_secret'))->toBe('webhook-secret')
        // Encrypted at rest: the stored value is not the secret.
        ->and(DB::table('credentials')->where('name', 'webhook_secret')->value('value'))->not->toContain('webhook-secret')
        ->and(DB::table('credentials')->where('name', 'private_key')->value('value'))->not->toContain('PRIVATE KEY');

    // Signed as the App: a JWT, never the key itself.
    expect(collect($github->requests())->first(fn (Request $request): bool => str_ends_with($request->url(), '/app'))->header('Authorization')[0])
        ->toMatch('/^Bearer [\w-]+\.[\w-]+\.[\w-]+$/');

    Queue::assertPushed(SyncInstallation::class, fn (SyncInstallation $job): bool => $job->installationId === 1001 && $job->full);
});

it('saves nothing when GitHub does not accept the App ID and key', function () {
    Queue::fake();
    fakeGitHub()->respond('/app', ['message' => 'A JSON web token could not be decoded'], 401);

    $this->artisan('donna:github')
        ->expectsQuestion('App ID', '111')
        ->expectsQuestion('Private key', IntegrationFactory::privateKey())
        ->expectsQuestion('Webhook secret', 'webhook-secret')
        ->expectsOutputToContain('Nothing was saved')
        ->assertFailed();

    expect(Integration::count())->toBe(0)->and(Credential::count())->toBe(0);
    Queue::assertNothingPushed();
});

// Anyone can install a public App, so an installation on an account Josh didn't name is never synced.
it('records an installation on any other account as ignored and never syncs it', function () {
    Queue::fake();
    githubConnected();
    $josh = FakeGitHub::fixture('installations')[0];
    $stranger = [...$josh, 'id' => 2002, 'account' => [...$josh['account'], 'login' => 'somebody-else']];
    fakeGitHub()->respond('/app/installations', [$josh, $stranger]);

    $this->artisan('donna:github --sync')
        ->expectsOutputToContain('somebody-else: ignored')
        ->assertSuccessful();

    expect(Integration::github()->settings['installations']['2002'])->toEqual(['account' => 'somebody-else', 'status' => 'ignored']);

    Queue::assertPushed(SyncInstallation::class, 1);
    Queue::assertPushed(SyncInstallation::class, fn (SyncInstallation $job): bool => $job->installationId === 1001);
});
