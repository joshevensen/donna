<?php

use App\Ai\Agents\Donna;
use App\Catalog\Contracts\ModelList;
use App\Enums\CodeTaskFileKind;
use App\Enums\CodeTaskStatus;
use App\Enums\MessageAuthor;
use App\Extraction\Contracts\BatchClient;
use App\Files\Pdf\ParserExtractor;
use App\Files\Pdf\PdfTextExtractor;
use App\Jobs\EmbedMessage;
use App\Jobs\GenerateReply;
use App\Jobs\TagTopics;
use App\Memory\Context\ReplyContext;
use App\Models\Action;
use App\Models\CharacterProfile;
use App\Models\CodeTask;
use App\Models\Integration;
use App\Models\Issue;
use App\Models\Message;
use App\Models\Person;
use App\Models\Repository;
use App\Models\User;
use GuzzleHttp\Psr7\Request as Psr7Request;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Events\ToolFailed;
use Laravel\Ai\Events\ToolInvoked;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Prompts\EmbeddingsPrompt;
use Laravel\Ai\Responses\Data\ToolCall;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use NotificationChannels\WebPush\WebPushChannel;
use Symfony\Component\Mime\Email;
use Tests\Fakes\FakeBatchClient;
use Tests\Fakes\FakeGitHub;
use Tests\Fakes\FakeModelList;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests run against Postgres with pgvector, so vector and full-text
| queries are the real thing. Nothing reaches the network and nothing sleeps.
|
*/

pest()->extend(TestCase::class)
    ->use(LazilyRefreshDatabase::class)
    ->beforeEach(function () {
        Http::preventStrayRequests();
        Sleep::fake(syncWithCarbon: true);

        // Uploaded files never touch real storage, and PDF text is read by the
        // PHP reader whether or not this machine has `pdftotext`.
        Storage::fake();
        app()->bind(PdfTextExtractor::class, ParserExtractor::class);

        // Fetching a repository's code is git over the network: it only ever pretends here.
        // Other processes (ripgrep over a fixture repository) run for real.
        Process::fake(["'git' *" => Process::result()]);

        // Anthropic's model list answers from what a test gives it, and is empty otherwise.
        app()->instance(ModelList::class, new FakeModelList);
        config(['donna.code.working_copies' => storage_path('framework/testing/code-'.getmypid())]);
    })
    ->afterEach(fn () => File::deleteDirectory(config('donna.code.working_copies')))
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * A unit vector along one axis of the embedding space.
 *
 * Two texts given the same axis are identical to pgvector; different axes
 * are unrelated. Tests use it to decide what is "about" what.
 *
 * @return list<float>
 */
function embedding(int $axis): array
{
    $vector = array_fill(0, config('donna.models.embedding.dimensions'), 0.0);
    $vector[$axis] = 1.0;

    return $vector;
}

/**
 * The world as it is after the first deploy: Josh, Donna, and who she is.
 *
 * @return array{josh: Person, donna: Person, user: User}
 */
function donnaExists(): array
{
    $user = User::factory()->create();

    CharacterProfile::factory()->create();

    return [
        'user' => $user,
        'josh' => Person::factory()->josh()->create(['user_id' => $user->id]),
        'donna' => Person::factory()->donna()->create(),
    ];
}

/**
 * Make the requests that follow come from the web app, so they carry its
 * cookie session the way a browser's do.
 *
 * A test's requests share one application, which would remember who was
 * signed in. Forgetting that after each request leaves the session as the
 * only thing that carries a sign-in, as it is in a real browser.
 */
function fromWebApp(): void
{
    test()->withHeader('Origin', config('app.url'));

    Event::listen(RequestHandled::class, function (): void {
        Auth::forgetGuards();
        Auth::setDefaultDriver('web');
        app()->forgetInstance('auth.driver');
    });
}

/**
 * Every email "sent" so far. Mail goes to an in-memory transport in tests,
 * so each one is the fully rendered message Josh would get.
 *
 * @return Collection<int, Email>
 */
function sentEmails(): Collection
{
    return collect(app('mailer')->getSymfonyTransport()->messages())
        ->map(fn ($sent): Email => $sent->getOriginalMessage())
        ->values();
}

/**
 * Ask for a sign-in email the way the web app does, and return the code and
 * link token it carried.
 *
 * @return array{code: string, token: string}
 */
function requestSignInEmail(string $email): array
{
    test()->postJson('/api/v1/auth/login-code', ['email' => $email])->assertAccepted();

    $body = sentEmails()->last()->getTextBody();

    return [
        'code' => str($body)->match('/\b(\d{6})\b/')->value(),
        'token' => str($body)->match('#/login/link/(\w{40})#')->value(),
    ];
}

/**
 * Upload a file the way the web app does: one multipart request.
 */
function upload(string $name, string $content): TestResponse
{
    return test()->post('/api/v1/files', ['file' => UploadedFile::fake()->createWithContent($name, $content)], ['Accept' => 'application/json']);
}

/**
 * A file from tests/Fixtures/files, as bytes.
 */
function fixtureFile(string $name): string
{
    return file_get_contents(__DIR__."/Fixtures/files/{$name}");
}

/**
 * Fake embeddings so that a text containing one of the given keywords lands
 * on that keyword's axis. Anything else lands on axis 0.
 *
 * @param  array<string, int>  $axes
 */
function fakeEmbeddings(array $axes = []): void
{
    Embeddings::fake(fn (EmbeddingsPrompt $prompt): array => array_map(function (string $input) use ($axes): array {
        foreach ($axes as $keyword => $axis) {
            if (str_contains(mb_strtolower($input), mb_strtolower($keyword))) {
                return embedding($axis);
            }
        }

        return embedding(0);
    }, $prompt->inputs));
}

/**
 * A message of Josh's with Donna's pending reply, as POST /messages leaves them.
 *
 * @return Message The pending reply; the message it answers is its `inReplyTo`.
 */
function pendingReplyTo(string $body): Message
{
    return Message::factory()->pending()->create([
        'in_reply_to_id' => Message::factory()->create(['body' => $body])->id,
    ]);
}

/**
 * Have Donna call her tools while replying to Josh, through the real reply
 * job, and return what each tool told her.
 *
 * @param  list<array{0: string, 1: array<string, mixed>}>  $calls  Tool name and arguments, in order.
 * @param  bool  $eval  Whether Josh's message was sent in eval mode.
 * @return list<string>
 */
function donnaCalls(array $calls, string $said = 'Go ahead.', bool $eval = false): array
{
    Queue::fake([EmbedMessage::class, TagTopics::class]);

    $results = [];

    Event::listen(ToolInvoked::class, function (ToolInvoked $event) use (&$results): void {
        $results[] = (string) $event->result;
    });

    Event::listen(ToolFailed::class, function (ToolFailed $event) use (&$results): void {
        $results[] = 'FAILED: '.$event->exception->getMessage();
    });

    Donna::fake([
        ...array_map(fn (array $call, int $index): ToolCall => new ToolCall("call_{$index}", $call[0], $call[1]), $calls, array_keys($calls)),
        'Done.',
    ]);

    $reply = pendingReplyTo($said);

    // Sent in eval mode: both halves carry the flag, as POST /messages leaves them.
    if ($eval) {
        $reply->inReplyTo->update(['meta' => ['eval' => true]]);
        $reply->update(['meta' => ['eval' => true]]);
    }

    GenerateReply::dispatchSync($reply);

    return $results;
}

/**
 * The reply `donnaCalls()` just had Donna write.
 */
function donnasReply(): Message
{
    return Message::query()->where('author', MessageAuthor::Donna)->latest('id')->firstOrFail();
}

/**
 * Swap the push services for a stand-in that answers each device the way
 * the test says, and records what was sent to it.
 *
 * @param  array<string, int>  $statuses  HTTP status by endpoint; anything not listed is accepted with 201.
 * @return Collection<int, array{endpoint: string, payload: array<string, mixed>, options: array<string, mixed>}> Filled as pushes go out.
 */
function fakePushServices(array $statuses = []): Collection
{
    $sent = collect();

    $webPush = Mockery::mock(WebPush::class);

    $webPush->shouldReceive('queueNotification')->andReturnUsing(function (Subscription $subscription, string $payload, array $options) use ($sent): void {
        $sent->push(['endpoint' => $subscription->getEndpoint(), 'payload' => json_decode($payload, true), 'options' => $options]);
    });

    $webPush->shouldReceive('flush')->andReturnUsing(function () use ($sent, $statuses): Generator {
        foreach ($sent as $push) {
            $status = $statuses[$push['endpoint']] ?? 201;

            yield new MessageSentReport(new Psr7Request('POST', $push['endpoint']), new Psr7Response($status), $status < 300);
        }
    });

    app()->when(WebPushChannel::class)->needs(WebPush::class)->give(fn () => $webPush);

    config(['donna.push.vapid' => ['subject' => null, 'public_key' => 'public', 'private_key' => 'private']]);

    return $sent;
}

/**
 * Answer Anthropic's model list with these, each from `FakeModelList::model()`.
 *
 * @param  list<array<string, mixed>>  $models
 */
function fakeModels(array $models): FakeModelList
{
    return tap(new FakeModelList($models), fn (FakeModelList $fake) => app()->instance(ModelList::class, $fake));
}

/**
 * Swap the batch API for an in-memory one.
 */
function fakeBatches(): FakeBatchClient
{
    return tap(new FakeBatchClient, fn (FakeBatchClient $fake) => app()->instance(BatchClient::class, $fake));
}

/**
 * The Claude Code scheduled task connected (`donna:claude-code`), with its
 * fire endpoint answering as the test says. Every fire is recorded.
 *
 * @return Collection<int, Request> Filled as fires go out.
 */
function claudeCodeFires(int $status = 200): Collection
{
    Integration::factory()->claudeCode()->create();

    $fires = collect();

    Http::fake(['api.anthropic.com/v1/claude_code/routines/*' => function (Request $request) use ($fires, $status) {
        $fires->push($request);

        return Http::response($status < 300
            ? ['type' => 'routine_fire', 'claude_code_session_id' => 'session_01', 'claude_code_session_url' => 'https://claude.ai/code/session_01']
            : ['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'Invalid token']], $status);
    }]);

    return $fires;
}

/**
 * GitHub as it is after `donna:github`: the App's three secrets stored, and
 * the App installed on Josh's account.
 */
function githubConnected(): Integration
{
    return Integration::factory()->installed()->withCredentials()->create();
}

/**
 * GitHub connected, with the App's write permissions accepted on Josh's
 * account, and Donna's copy of fibermade-app holding issue #42.
 *
 * @return array{repository: Repository, issue: Issue}
 */
function githubWritable(bool $private = true): array
{
    Integration::factory()->installed()->writable()->withCredentials()->create();

    $repository = Repository::factory()->named('fibermade-app')->create(['external_id' => '880001', 'private' => $private]);

    return [
        'repository' => $repository,
        'issue' => Issue::factory()->for($repository)->create(['number' => 42, 'external_id' => '5500042', 'title' => "Migrate a Shopify store's products and stock"]),
    ];
}

/**
 * Josh's tap on a card's button, from the web app.
 */
function joshTaps(Action $action, string $button = 'approve'): TestResponse
{
    return test()->actingAs(User::query()->firstOrFail())->postJson("/api/v1/actions/{$action->id}/{$button}");
}

/**
 * Answer GitHub's API from tests/Fixtures/github.
 */
function fakeGitHub(): FakeGitHub
{
    return new FakeGitHub;
}

/**
 * Deliver a webhook the way GitHub does: the raw body, signed with the secret.
 *
 * @param  array<string, mixed>|string  $payload  A payload, or the name of an event fixture ("issues.closed").
 */
function githubDelivers(string $event, array|string $payload, ?string $deliveryId = null, string $secret = 'webhook-secret'): TestResponse
{
    $body = json_encode(is_string($payload) ? FakeGitHub::fixture("event-{$payload}") : $payload, JSON_THROW_ON_ERROR);

    return test()->call('POST', '/api/webhooks/github', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_GITHUB_EVENT' => $event,
        'HTTP_X_GITHUB_DELIVERY' => $deliveryId ?? (string) Str::uuid(),
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret),
    ], content: $body);
}

/**
 * Have Donna answer, and return her reply and the context she was given.
 *
 * @return array{0: Message, 1: ReplyContext}
 */
function answerTo(string $body): array
{
    Donna::fake(['Okay.']);

    $reply = pendingReplyTo($body);

    GenerateReply::dispatchSync($reply);

    $context = null;

    Donna::assertNotPrompted(function (AgentPrompt $prompt) use (&$context): bool {
        $context = $prompt->agent->context;

        return false;
    });

    return [$reply->refresh(), $context];
}

/**
 * The Messages API's answer to a replayed request.
 *
 * @param  list<array<string, mixed>>  $content
 * @return array<string, mixed>
 */
function anthropicAnswer(array $content, string $model = 'claude-haiku-5-5'): array
{
    return [
        'id' => 'msg_replay',
        'type' => 'message',
        'role' => 'assistant',
        'model' => $model,
        'content' => $content,
        'stop_reason' => 'end_turn',
        'usage' => ['input_tokens' => 1000, 'output_tokens' => 50, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 0],
    ];
}

/**
 * A tagger's answer, as the replay gets it back.
 *
 * @param  list<int>  $ids
 * @param  list<string>  $new
 */
function taggerAnswer(array $ids, array $new): array
{
    return anthropicAnswer([['type' => 'text', 'text' => json_encode(['existing_topic_ids' => $ids, 'new_topics' => $new])]]);
}

/**
 * A file that belongs to a Code Task: its spec (`spec`), or one sent to it
 * (`mockup`, `screenshot`, `note`, `result`). It is tied to a message, and
 * kept when asked, as an older task's files are, so that being the task's
 * is the only thing that keeps it out of Files.
 */
function fileOfATask(string $as, ?Message $on = null, bool $kept = false): App\Models\File
{
    $image = in_array($as, ['screenshot', 'result'], true);
    $extension = $image ? 'png' : ($as === 'mockup' ? 'html' : 'md');

    $file = ($image ? App\Models\File::factory()->image() : App\Models\File::factory()->markdown())
        ->on($on ?? Message::factory()->create())
        ->state(['kept_at' => $kept ? now() : null])
        ->create(['name' => "task-44-{$as}-".Str::lower(Str::random(6)).".{$extension}"]);

    if ($as === 'spec') {
        CodeTask::factory()->create(['spec_file_id' => $file->id, 'status' => CodeTaskStatus::Draft]);
    } else {
        CodeTask::factory()->create()->files()->create(['file_id' => $file->id, 'kind' => CodeTaskFileKind::from($as)]);
    }

    return $file;
}
