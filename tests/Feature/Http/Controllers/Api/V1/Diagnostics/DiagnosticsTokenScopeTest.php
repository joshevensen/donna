<?php

use App\Models\ExtractionRun;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

/*
 | Who reaches the diagnostics API (task 4, AC-6, AC-7). It reads Josh's
 | memory, so it has its own token: that token reaches nothing else, and
 | nothing else reaches it. Read-only, forever.
 */

beforeEach(function () {
    donnaExists();
});

/**
 * The routes no token is needed for. Anything else under api/ must refuse a diagnostics token.
 */
const PUBLIC_API_ROUTES = [
    'api/v1/auth/login-code',
    'api/v1/auth/verify',
    'api/v1/auth/verify-link',
    'api/v1/auth/revoke',
    'api/webhooks/github',
];

function diagnosticsToken(): string
{
    return User::first()->createToken('diagnostics', ['diagnostics'])->plainTextToken;
}

// AC-6: a diagnostics token reaches every diagnostics route.
it('lets a diagnostics token read each diagnostics route', function (Closure $uri) {
    getJson($uri(), ['Authorization' => 'Bearer '.diagnosticsToken()])->assertOk();
})->with([
    'messages' => fn (): string => '/api/v1/diagnostics/messages',
    'a message' => fn (): string => '/api/v1/diagnostics/messages/'.Message::factory()->create()->id,
    'memory' => fn (): string => '/api/v1/diagnostics/memory',
    'extraction runs' => fn (): string => '/api/v1/diagnostics/extraction-runs',
    'an extraction run' => fn (): string => '/api/v1/diagnostics/extraction-runs/'.ExtractionRun::factory()->create()->id,
]);

// AC-6: the diagnostics routes take only a diagnostics token: not a full token, the web app's session, or a run's token (stopped at sign-in, which is stricter).
it('refuses everything but a diagnostics token on the diagnostics routes', function (Closure $request, int $status) {
    $request()->assertStatus($status);
})->with([
    'a full token' => [fn () => getJson('/api/v1/diagnostics/messages', ['Authorization' => 'Bearer '.User::first()->createToken('macbook')->plainTextToken]), 403],
    'a code-tasks token' => [fn () => getJson('/api/v1/diagnostics/memory', ['Authorization' => 'Bearer '.User::first()->createToken('orc-runs', ['code-tasks'])->plainTextToken]), 401],
    'the session' => [fn () => actingAs(User::first())->getJson('/api/v1/diagnostics/messages'), 403],
    'no sign-in' => [fn () => getJson('/api/v1/diagnostics/messages'), 401],
]);

// AC-7: every diagnostics route is a read, and the five the spec names are there.
it('has only GET routes under the diagnostics API', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route): bool => str_starts_with($route->uri(), 'api/v1/diagnostics'));

    expect($routes->map(fn ($route): string => $route->uri())->values()->all())->toEqualCanonicalizing([
        'api/v1/diagnostics/messages',
        'api/v1/diagnostics/messages/{message}',
        'api/v1/diagnostics/memory',
        'api/v1/diagnostics/extraction-runs',
        'api/v1/diagnostics/extraction-runs/{extractionRun}',
    ]);

    $routes->each(fn ($route) => expect(array_values(array_diff($route->methods(), ['GET', 'HEAD'])))->toBe([], "{$route->uri()} is not read-only"));
});

// AC-7: a diagnostics token reaches no other route of the API, whatever its method.
it('refuses a diagnostics token on every API route outside the diagnostics API', function () {
    $token = diagnosticsToken();

    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route): bool => str_starts_with($route->uri(), 'api/')
        && ! str_starts_with($route->uri(), 'api/v1/diagnostics')
        && ! in_array($route->uri(), PUBLIC_API_ROUTES, true));

    expect($routes)->not->toBeEmpty();

    $routes->each(function ($route) use ($token): void {
        $uri = preg_replace('/\{[^}]+\}/', '1', $route->uri());

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $status = test()->json($method, "/{$uri}", [], ['Authorization' => "Bearer {$token}"])->status();

            expect($status)->toBeIn([401, 403], "{$method} /{$uri} answered {$status} to a diagnostics token");
        }
    });
});
