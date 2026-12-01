<?php

use App\Http\Controllers\Api\V1\ActionController;
use App\Http\Controllers\Api\V1\Auth\LoginCodeController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\CostController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\FileBodyController;
use App\Http\Controllers\Api\V1\FileContentController;
use App\Http\Controllers\Api\V1\FileController;
use App\Http\Controllers\Api\V1\IssueController;
use App\Http\Controllers\Api\V1\LookupController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MessageController;
use App\Http\Controllers\Api\V1\MessageRetryController;
use App\Http\Controllers\Api\V1\PersonController;
use App\Http\Controllers\Api\V1\PresenceController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Controllers\Api\V1\PullRequestController;
use App\Http\Controllers\Api\V1\PushSubscriptionController;
use App\Http\Controllers\Api\V1\RepositoryController;
use App\Http\Controllers\Webhooks\GitHubWebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    /*
    |--------------------------------------------------------------------------
    | Signing in to the web app
    |--------------------------------------------------------------------------
    |
    | Cookie sessions for the web app. API tokens come from `donna:token`
    | and never pass through here.
    |
    */

    Route::prefix('auth')->name('auth.')->group(function () {
        Route::post('login-code', [LoginCodeController::class, 'store'])
            ->middleware('throttle:login-code')
            ->name('login-code');

        Route::middleware('throttle:sign-in')->group(function () {
            Route::post('verify', [SessionController::class, 'store'])->name('verify');
            Route::post('verify-link', [SessionController::class, 'storeFromLink'])->name('verify-link');
            Route::post('revoke', [SessionController::class, 'revoke'])->middleware('signed:relative')->name('revoke');
        });

        Route::middleware('auth:sanctum')->group(function () {
            Route::post('logout', [SessionController::class, 'destroy'])->name('logout');
            Route::post('logout-everywhere', [SessionController::class, 'destroyAll'])->name('logout-everywhere');
        });
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [MeController::class, 'show'])->name('me.show');

        // Sends and retries start a model call, so they are the ones that are limited.
        Route::apiResource('messages', MessageController::class)
            ->only(['index', 'store', 'show'])
            ->middlewareFor('store', 'throttle:messages');

        Route::post('messages/{message}/retry', [MessageRetryController::class, 'store'])
            ->middleware('throttle:messages')
            ->name('messages.retry.store');

        // Files. Uploads are limited; there is no delete: that is Donna's to do, when asked.
        Route::apiResource('files', FileController::class)
            ->only(['index', 'store', 'show'])
            ->middlewareFor('store', 'throttle:files');

        Route::patch('files/{file}', [FileController::class, 'update'])->name('files.update');
        Route::put('files/{file}', [FileBodyController::class, 'update'])->name('files.body.update');
        Route::get('files/{file}/content', [FileContentController::class, 'show'])->name('files.content.show');

        // Web Push for the device making the request, and whether the app is open on it.
        Route::post('push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push-subscriptions.store');
        Route::delete('push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push-subscriptions.destroy');
        Route::delete('presence', [PresenceController::class, 'destroy'])->name('presence.destroy');

        // Josh's taps on an approval card, and /decline. The only way a waiting action ever runs:
        // Donna has no tool that calls these.
        Route::post('actions/decline', [ActionController::class, 'declineAll'])->name('actions.decline-all');
        Route::post('actions/{action}/approve', [ActionController::class, 'approve'])->name('actions.approve');
        Route::post('actions/{action}/decline', [ActionController::class, 'decline'])->name('actions.decline');

        // What the slash commands show: read-only, answered by queries, no model call.
        Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
        Route::get('people', [PersonController::class, 'index'])->name('people.index');
        Route::get('costs', [CostController::class, 'index'])->name('costs.index');

        // Josh's repos as Donna has them synced, for /repos, /issue, /doc and the viewer.
        // Read-only: they read her own tables, never GitHub.
        Route::get('repositories', [RepositoryController::class, 'index'])->name('repositories.index');
        Route::get('repositories/{repository}', [RepositoryController::class, 'show'])->name('repositories.show');
        Route::get('issues/{issue}', [IssueController::class, 'show'])->name('issues.show');
        Route::get('pull-requests/{pullRequest}', [PullRequestController::class, 'show'])->name('pull-requests.show');
        Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
        Route::get('lookup', LookupController::class)->name('lookup');
    });
});

/*
|--------------------------------------------------------------------------
| Webhooks
|--------------------------------------------------------------------------
|
| Called by outside services, not by Donna's clients, so they sit outside
| /api/v1 and outside sign-in. Each checks its sender's signature. There is
| deliberately no rate limit: GitHub doesn't redeliver a refused delivery on
| its own, so a 429 during a burst would lose events until the hourly
| catch-up.
|
*/

Route::post('webhooks/github', GitHubWebhookController::class)->name('webhooks.github');
