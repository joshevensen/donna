<?php

use App\Http\Controllers\Api\V1\ActionController;
use App\Http\Controllers\Api\V1\Auth\LoginCodeController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\CodeTaskController;
use App\Http\Controllers\Api\V1\CostController;
use App\Http\Controllers\Api\V1\Diagnostics\ExtractionRunController;
use App\Http\Controllers\Api\V1\Diagnostics\MemoryController as DiagnosticMemoryController;
use App\Http\Controllers\Api\V1\Diagnostics\MessageController as DiagnosticMessageController;
use App\Http\Controllers\Api\V1\DiscussionController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\EvalModeController;
use App\Http\Controllers\Api\V1\FileBodyController;
use App\Http\Controllers\Api\V1\FileContentController;
use App\Http\Controllers\Api\V1\FileController;
use App\Http\Controllers\Api\V1\IssueController;
use App\Http\Controllers\Api\V1\LookupController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MessageController;
use App\Http\Controllers\Api\V1\MessageRetryController;
use App\Http\Controllers\Api\V1\ModelController;
use App\Http\Controllers\Api\V1\PersonController;
use App\Http\Controllers\Api\V1\Plugins\RunController;
use App\Http\Controllers\Api\V1\Plugins\TaskController;
use App\Http\Controllers\Api\V1\Plugins\TaskFileController;
use App\Http\Controllers\Api\V1\PresenceController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Controllers\Api\V1\PullRequestController;
use App\Http\Controllers\Api\V1\PushSubscriptionController;
use App\Http\Controllers\Api\V1\RepositoryController;
use App\Http\Controllers\Webhooks\GitHubWebhookController;
use App\Http\Middleware\EnsureCodeTasksToken;
use App\Http\Middleware\EnsureDiagnosticsToken;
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

        // Discussion mode: kept on the server so every device sees the same state. Saving it sends nothing.
        Route::put('me/discussion', [DiscussionController::class, 'update'])->name('me.discussion.update');

        // Eval mode, the `/eval` command: also kept on the server. Turning it on posts what is waiting for review.
        Route::put('me/eval', [EvalModeController::class, 'update'])->name('me.eval.update');

        // Sends and retries start a model call, so they are the ones that are limited.
        Route::apiResource('messages', MessageController::class)
            ->only(['index', 'store', 'show'])
            ->middlewareFor('store', 'throttle:messages');

        Route::post('messages/{message}/retry', [MessageRetryController::class, 'store'])
            ->middleware('throttle:messages')
            ->name('messages.retry.store');

        // Files. Uploads are limited. A delete is soft, from the viewer or by asking Donna, and she can bring it back.
        Route::apiResource('files', FileController::class)
            ->only(['index', 'store', 'show', 'destroy'])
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
        Route::get('models', [ModelController::class, 'index'])->name('models.index');

        // Josh's repos as Donna has them synced, for /repos, /doc and the viewer.
        // Read-only: they read her own tables, never GitHub.
        Route::get('repositories', [RepositoryController::class, 'index'])->name('repositories.index');
        Route::get('repositories/{repository}', [RepositoryController::class, 'show'])->name('repositories.show');
        Route::get('issues/{issue}', [IssueController::class, 'show'])->name('issues.show');
        Route::get('pull-requests/{pullRequest}', [PullRequestController::class, 'show'])->name('pull-requests.show');
        Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
        Route::get('lookup', LookupController::class)->name('lookup');

        // Code Tasks, for the chat to link to. Read-only: Josh changes them by telling Donna.
        Route::get('code-tasks', [CodeTaskController::class, 'index'])->name('code-tasks.index');
        Route::get('code-tasks/{codeTask}', [CodeTaskController::class, 'show'])->name('code-tasks.show');
    });

    /*
    |--------------------------------------------------------------------------
    | Donna's plugins
    |--------------------------------------------------------------------------
    |
    | What the two plugins in `plugins/` call: `/donna-run:build` in the runs
    | Donna fires, and `/donna:mockup` and `/donna:update` wherever Josh
    | works. Only a token made with `--abilities=code-tasks` gets in, never a
    | full token or the web app's session, and such a token gets nowhere else
    | (`App\Auth\TokenScope`). Each plugin's `scripts/donna` is the client,
    | and a test sends its requests through these routes.
    |
    */

    Route::prefix('plugins')->name('plugins.')->middleware(['auth:sanctum', EnsureCodeTasksToken::class])->group(function () {
        Route::get('code-tasks/next', [TaskController::class, 'next'])->name('code-tasks.next');
        Route::get('code-tasks/{codeTask}', [TaskController::class, 'show'])->whereNumber('codeTask')->name('code-tasks.show');
        Route::get('code-tasks/{codeTask}/files/{file}', [TaskFileController::class, 'show'])->name('code-tasks.files.show');
        Route::post('code-tasks/{codeTask}/files', [TaskFileController::class, 'store'])->name('code-tasks.files.store');
        Route::post('code-tasks/{codeTask}/claim', [RunController::class, 'claim'])->name('code-tasks.claim');
        Route::post('code-tasks/{codeTask}/pull-request', [RunController::class, 'pullRequest'])->name('code-tasks.pull-request');
        Route::post('code-tasks/{codeTask}/blocked', [RunController::class, 'blocked'])->name('code-tasks.blocked');
        Route::post('code-tasks/{codeTask}/ready', [RunController::class, 'ready'])->name('code-tasks.ready');
    });

    /*
    |--------------------------------------------------------------------------
    | Diagnostics
    |--------------------------------------------------------------------------
    |
    | How Donna is working, for Claude Code to analyze in a session of its own:
    | what she was given for a reply and what was left out, what she knows, and
    | what the daily extraction decided. Read-only, forever: every route here is
    | a GET, and a test fails for one that isn't. Only a token made with
    | `--abilities=diagnostics` gets in, never a full token, a code run's token
    | or the web app's session, and such a token gets nowhere else
    | (`App\Auth\TokenScope`).
    |
    */

    Route::prefix('diagnostics')->name('diagnostics.')->middleware(['auth:sanctum', EnsureDiagnosticsToken::class])->group(function () {
        Route::get('messages', [DiagnosticMessageController::class, 'index'])->name('messages.index');
        Route::get('messages/{message}', [DiagnosticMessageController::class, 'show'])->whereNumber('message')->name('messages.show');
        Route::get('memory', [DiagnosticMemoryController::class, 'index'])->name('memory.index');
        Route::get('extraction-runs', [ExtractionRunController::class, 'index'])->name('extraction-runs.index');
        Route::get('extraction-runs/{extractionRun}', [ExtractionRunController::class, 'show'])->whereNumber('extractionRun')->name('extraction-runs.show');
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
