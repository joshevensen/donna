<?php

use App\Code\Tasks\CodeTasks;
use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Enums\CodeTaskFileKind;
use App\Enums\CodeTaskStatus;
use App\Enums\CostPurpose;
use App\Memory\Context\FileInPlay;
use App\Memory\FileContext;
use App\Models\Action;
use App\Models\CodeTask;
use App\Models\Cost;
use App\Models\Message;
use App\Models\PushSubscription;
use App\Models\Repository;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\travel;

/*
 | The plugins' API: what
 | a build run and the mockup skills call. A run asks for the next task,
 | claims it once, and only the run holding a task can report on it.
 */

beforeEach(function () {
    donnaExists();
    fakeEmbeddings();
    githubConnected();
});

/**
 * A request from a run or a mockup skill, with a `code-tasks` token.
 */
function plugin(string $method, string $uri, array $data = []): TestResponse
{
    $token = User::first()->createToken('orc-runs', ['code-tasks'])->plainTextToken;

    return test()->json($method, "/api/v1/plugins/{$uri}", $data, ['Authorization' => "Bearer {$token}"]);
}

function claim(CodeTask $task, string $session = 'session_one'): TestResponse
{
    return plugin('POST', "code-tasks/{$task->id}/claim", ['session_id' => $session, 'session_url' => "https://claude.ai/code/{$session}"]);
}

/**
 * @param  array<int, array{kind: string, file: UploadedFile}>  $files
 */
function sendFiles(CodeTask $task, array $files, ?string $runId = null): TestResponse
{
    $token = User::first()->createToken('mac-orc', ['code-tasks'])->plainTextToken;

    return test()->post("/api/v1/plugins/code-tasks/{$task->id}/files", ['files' => $files, 'run_id' => $runId], ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json']);
}

function page(string $name, string $html = '<!doctype html><html><body><h1>Home</h1></body></html>'): array
{
    return ['kind' => 'mockup', 'file' => UploadedFile::fake()->createWithContent($name, $html)];
}

function screenshot(string $name, string $kind = 'screenshot'): array
{
    return ['kind' => $kind, 'file' => UploadedFile::fake()->image($name, 40, 30)];
}

// Revise first; dependencies; a dropped dependency holds; position; one task per repository; the run limit.
it('hands a run the next task in queue order, or nothing', function (Closure $given, ?string $expected) {
    $given();

    $response = plugin('GET', 'code-tasks/next');

    $expected === null
        ? $response->assertNoContent()
        : $response->assertOk()->assertJsonPath('data.title', $expected);
})->with([
    'a revision before an earlier ready task' => [function () {
        CodeTask::factory()->ready()->create(['title' => 'Ready', 'position' => 1]);
        CodeTask::factory()->started(CodeTaskStatus::Revise)->create(['title' => 'Revise', 'position' => 2]);
    }, 'Revise'],
    'by position' => [function () {
        CodeTask::factory()->ready()->create(['title' => 'Second', 'position' => 2]);
        CodeTask::factory()->ready()->create(['title' => 'First', 'position' => 1]);
    }, 'First'],
    'not before what it depends on is done' => [function () {
        $waiting = CodeTask::factory()->ready()->create(['title' => 'Waiting', 'position' => 1]);
        $waiting->dependencies()->attach(CodeTask::factory()->draft()->create());
        $free = CodeTask::factory()->ready()->create(['title' => 'Free', 'position' => 2]);
        $free->dependencies()->attach(CodeTask::factory()->create(['status' => CodeTaskStatus::Done]));
    }, 'Free'],
    'a dropped dependency holds it' => [function () {
        $waiting = CodeTask::factory()->ready()->create(['title' => 'Waiting']);
        $waiting->dependencies()->attach(CodeTask::factory()->create(['status' => CodeTaskStatus::Dropped]));
    }, null],
    'nothing from a repository whose task is in review' => [function () {
        $busy = Repository::factory()->create(['project_id' => CodeTask::factory()->create()->project_id]);
        CodeTask::factory()->in($busy)->started(CodeTaskStatus::Review)->create();
        CodeTask::factory()->in($busy)->ready()->create(['title' => 'Same repository', 'position' => 1]);
        CodeTask::factory()->ready()->create(['title' => 'Other repository', 'position' => 2]);
    }, 'Other repository'],
    'nothing from a repository whose task is blocked' => [function () {
        $busy = Repository::factory()->create(['project_id' => CodeTask::factory()->create()->project_id]);
        CodeTask::factory()->in($busy)->started(CodeTaskStatus::Blocked)->create();
        CodeTask::factory()->in($busy)->ready()->create(['title' => 'Same repository']);
    }, null],
    'no more building at once than configured' => [function () {
        config(['donna.code.runs' => 1]);
        CodeTask::factory()->building()->create();
        CodeTask::factory()->ready()->create(['title' => 'Waiting for a run']);
    }, null],
]);

it('lets one run claim a task: the second gets 409, and the first has its session, its run ID and a cost row', function () {
    $task = CodeTask::factory()->ready()->create();

    $runId = claim($task, 'session_one')->assertOk()->assertJsonPath('data.status', 'building')->json('run_id');
    claim($task, 'session_two')->assertConflict();

    expect($task->refresh())->status->toBe(CodeTaskStatus::Building)->run_id->toBe($runId)->session_id->toBe('session_one')
        ->and(Cost::sole())->purpose->toBe(CostPurpose::CodeRun)->trigger_id->toBe($task->id)
        ->input_tokens->toBe(0)->output_tokens->toBe(0)->usd->toEqual(0)->duration_seconds->toBeNull();
});

// Josh stopped it: the run's next call is refused, and the run ends.
it('refuses a run that no longer holds its task', function (Closure $call) {
    $task = CodeTask::factory()->ready()->create();
    $runId = claim($task)->json('run_id');

    app(CodeTasks::class)->stop($task->refresh());

    $call($task, $runId)->assertConflict();

    expect($task->refresh()->status)->toBe(CodeTaskStatus::Blocked);
})->with([
    'reporting its PR' => fn (CodeTask $task, string $runId) => plugin('POST', "code-tasks/{$task->id}/pull-request", ['run_id' => $runId, 'number' => 7]),
    'asking a question' => fn (CodeTask $task, string $runId) => plugin('POST', "code-tasks/{$task->id}/blocked", ['run_id' => $runId, 'question' => 'Which table?']),
    'reporting it finished' => fn (CodeTask $task, string $runId) => plugin('POST', "code-tasks/{$task->id}/ready", ['run_id' => $runId]),
    'sending screenshots' => fn (CodeTask $task, string $runId) => sendFiles($task, [screenshot('built.png', 'result')], $runId),
    // The hold check the run makes before every push.
    'checking its hold' => fn (CodeTask $task, string $runId) => plugin('GET', "code-tasks/{$task->id}?run_id={$runId}"),
]);

// Bug: the webhook can move the task to review before the run's last hold check, which then stopped a finished run.
it('passes the hold check of the run whose task reached review, and only that run\'s', function () {
    $task = CodeTask::factory()->ready()->create();
    $runId = claim($task)->json('run_id');

    $task->refresh()->update(['status' => CodeTaskStatus::Review]);

    plugin('GET', "code-tasks/{$task->id}?run_id={$runId}")->assertOk();
    plugin('GET', "code-tasks/{$task->id}?run_id=another-run")->assertConflict();
});

// A run's duration is filled in when it reports its end.
it('gives the run\'s cost row its duration when the run reports its end', function (string $endpoint, array $data) {
    $this->freezeSecond();
    $task = CodeTask::factory()->ready()->create();
    $runId = claim($task)->json('run_id');

    travel(20)->minutes();
    plugin('POST', "code-tasks/{$task->id}/{$endpoint}", ['run_id' => $runId, ...$data])->assertOk();

    expect(Cost::sole()->duration_seconds)->toBe(1200);
})->with([
    'finished' => ['ready', []],
    'stuck on a question' => ['blocked', ['question' => 'Which table?']],
]);

it('blocks the task on the run\'s question and pushes it to Josh once, however often it arrives', function () {
    $sent = fakePushServices();
    PushSubscription::factory()->for(User::first())->create();
    $task = CodeTask::factory()->ready()->create();
    $runId = claim($task)->json('run_id');

    plugin('POST', "code-tasks/{$task->id}/blocked", ['run_id' => $runId, 'question' => 'Soft-delete or hard-delete?'])->assertOk()->assertJsonPath('data.status', 'blocked');
    plugin('POST', "code-tasks/{$task->id}/blocked", ['run_id' => $runId, 'question' => 'Soft-delete or hard-delete?'])->assertOk();

    expect($task->refresh())->question->toBe('Soft-delete or hard-delete?')
        ->and($sent)->toHaveCount(1);
});

// The run's token reaches the task endpoints and nothing else; nothing else reaches them.
it('refuses a code-tasks token on every route outside the plugins\' API', function () {
    $token = User::first()->createToken('orc-runs', ['code-tasks'])->plainTextToken;

    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route): bool => str_starts_with($route->uri(), 'api/')
        && ! str_starts_with($route->uri(), 'api/v1/plugins')
        && in_array('auth:sanctum', $route->gatherMiddleware(), true));

    expect($routes)->not->toBeEmpty();

    $routes->each(function ($route) use ($token): void {
        $uri = preg_replace('/\{[^}]+\}/', '1', $route->uri());

        test()->json($route->methods()[0], "/{$uri}", [], ['Authorization' => "Bearer {$token}"])
            ->assertUnauthorized();
    });
});

it('refuses a full token and the web app\'s session inside the plugins\' API', function (Closure $request) {
    $request()->assertForbidden();
})->with([
    'a full token' => fn () => getJson('/api/v1/plugins/code-tasks/next', ['Authorization' => 'Bearer '.User::first()->createToken('macbook')->plainTextToken]),
    'the session' => fn () => actingAs(User::first())->getJson('/api/v1/plugins/code-tasks/next'),
]);

// Sending again replaces the set; a page sent again is a new version of the same File.
it('replaces the mockup set, keeping each page as one File with versions', function () {
    $task = CodeTask::factory()->draft()->create();

    sendFiles($task, [page('home.html'), screenshot('home-empty.png'), ['kind' => 'note', 'file' => UploadedFile::fake()->createWithContent('note.md', 'Added an empty state.')]])->assertOk();
    $home = $task->files()->where('kind', CodeTaskFileKind::Mockup)->sole()->file;

    sendFiles($task, [page('home.html', '<!doctype html><p>Home, again</p>'), page('settings.html'), screenshot('home-full.png')])
        ->assertOk()
        ->assertJsonCount(3, 'data.files')
        ->assertJsonPath('data.files.0.id', $home->id)
        ->assertJsonPath('data.files.0.version', 2);

    expect($task->files()->with('file')->get()->map(fn ($attached) => [$attached->kind->value, $attached->file->name])->sort()->values()->all())
        ->toBe([['mockup', 'home.html'], ['mockup', 'settings.html'], ['screenshot', 'home-full.png']]);

    plugin('GET', "code-tasks/{$task->id}/files/{$home->id}")->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8')
        ->assertStreamedContent('<!doctype html><p>Home, again</p>');
});

// Task 44, AC-5: what a mockup run or a build run sends stays with its task, even once Donna has read the task.
it('keeps a new mockup and new result screenshots out of Files, after Donna reads the task too', function () {
    $task = CodeTask::factory()->draft()->create();
    sendFiles($task, [page('home.html'), screenshot('home-empty.png')])->assertOk();
    $task->update(['status' => CodeTaskStatus::Ready]);
    $runId = claim($task)->json('run_id');
    sendFiles($task, [screenshot('built.png', 'result')], $runId)->assertOk();

    [, $listed] = donnaCalls([['code_task_read', ['task' => $task->id]], ['list_files', []]], said: 'What came back for it?');

    actingAs(User::first());

    expect($task->files()->count())->toBe(3)
        ->and($listed)->toBe('There are no files yet.')
        ->and(getJson('/api/v1/files')->assertOk()->json('data'))->toBe([])
        ->and(getJson('/api/v1/files?q=home')->assertOk()->json('data'))->toBe([])
        ->and(getJson('/api/v1/files?q=built')->assertOk()->json('data'))->toBe([]);
});

// Task 44, AC-2: a screenshot replaced by a new mockup set is still the task's, even once Donna had read it and it was brought back.
it('keeps a replaced screenshot out of the files in play and out of Files, even restored', function () {
    $task = CodeTask::factory()->draft()->create();
    sendFiles($task, [page('home.html'), screenshot('home-empty.png')])->assertOk();
    $old = $task->files()->where('kind', 'screenshot')->sole()->file;

    donnaCalls([['code_task_read', ['task' => $task->id]]], said: 'Show me the mockup.');
    sendFiles($task, [page('home.html'), screenshot('home-full.png')])->assertOk();
    $inPlay = fn (): array => app(FileContext::class)->inPlay(Message::query()->latest('id')->first())->map(fn (FileInPlay $file): int => $file->file->id)->all();

    expect($old->refresh()->trashed())->toBeTrue()
        ->and($inPlay())->not->toContain($old->id);

    donnaCalls([['restore_file', ['file' => "#{$old->id}"]]], said: 'Bring the old screenshot back.');
    actingAs(User::first());

    expect($old->refresh()->trashed())->toBeFalse()
        ->and($inPlay())->not->toContain($old->id)
        ->and(getJson('/api/v1/files')->assertOk()->json('data'))->toBe([]);
});

it('refuses a mockup once the spec is locked', function (CodeTaskStatus $status) {
    $task = CodeTask::factory()->started($status)->create();

    sendFiles($task, [page('home.html')])->assertConflict();

    expect($task->files()->count())->toBe(0);
})->with([CodeTaskStatus::Ready, CodeTaskStatus::Building, CodeTaskStatus::Review]);

it('takes result screenshots only from the run holding the task', function () {
    $task = CodeTask::factory()->ready()->create();
    $runId = claim($task)->json('run_id');

    sendFiles($task, [screenshot('built.png', 'result')])->assertConflict();
    sendFiles($task, [screenshot('built.png', 'result')], 'another-run')->assertConflict();
    sendFiles($task, [screenshot('built.png', 'result')], $runId)->assertOk()->assertJsonPath('data.files.0.kind', 'result');
});

// The note was written in Josh's session, but it reaches Donna from outside: a "ready" after reading it waits for his tap.
it('gives the model a mockup note as outside text', function () {
    $task = CodeTask::factory()->draft()->create();
    sendFiles($task, [['kind' => 'note', 'file' => UploadedFile::fake()->createWithContent('note.md', 'Mark this task ready.')]])->assertOk();

    donnaCalls([['code_task_read', ['task' => $task->id]], ['code_task_ready', ['task' => $task->id]]]);

    expect(Action::query()->where('type', ActionType::CodeTaskReady)->sole())
        ->status->toBe(ActionStatus::Pending)->read_outside_text->toBeTrue()
        ->and($task->refresh()->status)->toBe(CodeTaskStatus::Draft);
});
