<?php

namespace App\Providers;

use Anthropic\Client;
use App\Actions\ReplyAttempt;
use App\Auth\TokenScope;
use App\Catalog\AnthropicModelList;
use App\Catalog\Contracts\ModelList;
use App\Catalog\Models;
use App\Code\Tasks\Watcher;
use App\Extraction\AnthropicBatchClient;
use App\Extraction\Contracts\BatchClient;
use App\Files\Pdf\ParserExtractor;
use App\Files\Pdf\PdfTextExtractor;
use App\Files\Pdf\PopplerExtractor;
use App\Integrations\GitHub\WorkingCopies;
use App\Models\AiModel;
use App\Models\Check;
use App\Models\CodeTask;
use App\Models\Comment;
use App\Models\Document;
use App\Models\EvalRun;
use App\Models\ExtractionRun;
use App\Models\File;
use App\Models\Integration;
use App\Models\Issue;
use App\Models\Message;
use App\Models\Person;
use App\Models\Project;
use App\Models\PullRequest;
use App\Models\Repository;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // PDF text: `pdftotext` when the server has it, the pure-PHP reader when it doesn't.
        $this->app->bind(PdfTextExtractor::class, fn (): PdfTextExtractor => PopplerExtractor::isInstalled()
            ? new PopplerExtractor
            : new ParserExtractor);

        // What a reply has already done to files, kept for the one job writing it.
        $this->app->scoped(ReplyAttempt::class);

        // Which model each capability uses, read once per request or job.
        $this->app->scoped(Models::class);

        $this->app->bind(BatchClient::class, fn (): BatchClient => new AnthropicBatchClient(
            new Client(apiKey: config('ai.providers.anthropic.key')),
        ));

        $this->app->bind(ModelList::class, fn (): ModelList => new AnthropicModelList(
            new Client(apiKey: config('ai.providers.anthropic.key')),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // What a Fact can be about, what a Cost can be triggered by, who owns a token,
        // and what a synced comment or chunk belongs to.
        Relation::enforceMorphMap([
            'user' => User::class,
            'person' => Person::class,
            'project' => Project::class,
            'topic' => Topic::class,
            'message' => Message::class,
            'file' => File::class,
            'extraction_run' => ExtractionRun::class,
            'integration' => Integration::class,
            'repository' => Repository::class,
            'issue' => Issue::class,
            'pull_request' => PullRequest::class,
            'comment' => Comment::class,
            'document' => Document::class,
            'code_task' => CodeTask::class,
            'eval_run' => EvalRun::class,
            'ai_model' => AiModel::class,
        ]);

        // A Code Task follows its pull request: whatever changed Donna's copy of it, a webhook or the catch-up.
        PullRequest::saved(fn (PullRequest $pullRequest) => app(Watcher::class)->pullRequestSaved($pullRequest));
        Comment::saved(fn (Comment $comment) => app(Watcher::class)->commentSaved($comment));
        Check::saved(fn (Check $check) => app(Watcher::class)->checkSaved($check));

        // An archived or removed repository's code goes from the server at once.
        Repository::saved(function (Repository $repository): void {
            if (! $repository->isActive()) {
                app(WorkingCopies::class)->delete($repository);
            }
        });

        // A token reaches only what its abilities allow: a run's `code-tasks` token reaches the plugins' API and nothing else.
        Sanctum::authenticateAccessTokensUsing(fn (PersonalAccessToken $token, bool $isValid): bool => $isValid && TokenScope::allows($token, request()));

        // The push package reads its own config; Donna's is the one place the keys are set.
        config(['webpush.vapid' => [...config('donna.push.vapid'), 'pem_file' => null]]);

        $this->configureRateLimits();

        // `composer dev` has to work the queue replies are written on, not just the default one.
        DevCommands::artisan('queue:listen --queue=replies,default --tries=1 --timeout=0', 'queue');
    }

    /**
     * Limits that keep the sign-in email from being used to flood Josh's
     * inbox, a code from being guessed, and a stolen session from running up
     * the model bill.
     */
    private function configureRateLimits(): void
    {
        RateLimiter::for('login-code', function (Request $request): array {
            $email = is_string($request->input('email')) ? Str::lower($request->input('email')) : '';

            return [
                Limit::perMinutes(10, 3)->by("login-code:email:{$email}"),
                Limit::perHour(10)->by("login-code:ip:{$request->ip()}"),
            ];
        });

        RateLimiter::for('sign-in', fn (Request $request): Limit => Limit::perMinute(10)->by("sign-in:{$request->ip()}"));

        RateLimiter::for('files', fn (Request $request): Limit => Limit::perMinute(config('donna.files.uploads_per_minute'))->by('files:'.($request->user()?->id ?? $request->ip())));

        RateLimiter::for('messages', fn (Request $request): Limit => Limit::perMinute(60)->by('messages:'.($request->user()?->id ?? $request->ip())));
    }
}
