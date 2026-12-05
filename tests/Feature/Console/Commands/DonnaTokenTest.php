<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\getJson;

it('creates a token for Josh that the API accepts', function () {
    ['user' => $user] = donnaExists();

    Artisan::call('donna:token', ['name' => 'macbook']);

    $token = str(Artisan::output())->match('/^\d+\|\w+$/m')->value();

    expect(PersonalAccessToken::sole())
        ->name->toBe('macbook')
        ->tokenable_id->toBe($user->id);

    getJson('/api/v1/messages', ['Authorization' => "Bearer {$token}"])->assertOk();
});

// phase-6.md, Security: a run's token reaches only the Orc API.
it('creates a code-tasks token that reaches only the Orc API', function () {
    donnaExists();

    Artisan::call('donna:token', ['name' => 'orc-runs', '--abilities' => 'code-tasks']);

    $token = str(Artisan::output())->match('/^\d+\|\w+$/m')->value();

    getJson('/api/v1/plugins/code-tasks/next', ['Authorization' => "Bearer {$token}"])->assertNoContent();

    // Each request signs in afresh, as it does on the server.
    Auth::forgetGuards();
    getJson('/api/v1/messages', ['Authorization' => "Bearer {$token}"])->assertUnauthorized();
});

it('revokes every token with a label at once, and only those', function () {
    ['user' => $user] = donnaExists();
    $leaked = $user->createToken('mac-orc', ['code-tasks'])->plainTextToken;
    $user->createToken('macbook');

    $this->artisan('donna:token', ['--revoke' => 'mac-orc'])->assertSuccessful();

    expect(PersonalAccessToken::pluck('name')->all())->toBe(['macbook']);
    getJson('/api/v1/plugins/code-tasks/next', ['Authorization' => "Bearer {$leaked}"])->assertUnauthorized();
});
