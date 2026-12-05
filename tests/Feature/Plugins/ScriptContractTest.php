<?php

use App\Enums\CodeTaskFileKind;
use App\Enums\CodeTaskStatus;
use App\Models\CodeTask;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Testing\TestResponse;

/*
 | The contract between Donna's plugins and her API (phase-6.1.md, Testing).
 | Each request the plugins' real `scripts/donna` would send, printed by its
 | dry run, goes through Donna's own route. The first real run failed at its
 | claim because the script and the API were built against two readings of
 | one contract; this is what fails when they drift again.
 */

beforeEach(function () {
    donnaExists();
    fakeEmbeddings();
    githubConnected();

    $this->dir = sys_get_temp_dir().'/donna-contract-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->dir);
});

afterEach(function () {
    File::deleteDirectory($this->dir);
});

/**
 * What the plugin's script would send, from its dry run.
 *
 * @param  list<string>  $arguments
 * @param  array<string, string|false>  $env
 * @return array{method: string, path: string, query: array<string, string>, json?: array<string, mixed>, multipart?: list<array<string, string>>}
 */
function scriptRequest(string $plugin, array $arguments, array $env = []): array
{
    $result = Process::path(test()->dir)
        ->env(['DONNA_DRY_RUN' => '1', 'DONNA_URL' => false, 'DONNA_TOKEN' => false, 'CLAUDE_CODE_REMOTE_SESSION_ID' => false, 'CLAUDE_CODE_SESSION_ID' => false, ...$env])
        ->run([base_path("plugins/{$plugin}/scripts/donna"), ...$arguments]);

    expect($result->successful())->toBeTrue($result->errorOutput());

    return json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * Send what the script printed through Donna's route, with a `code-tasks` token.
 *
 * @param  array{method: string, path: string, query: array<string, string>, json?: array<string, mixed>, multipart?: list<array<string, string>>}  $request
 */
function throughDonna(array $request): TestResponse
{
    $token = User::first()->createToken('donna-runs', ['code-tasks'])->plainTextToken;
    $headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    $uri = $request['path'].($request['query'] === [] ? '' : '?'.http_build_query($request['query']));

    if (! isset($request['multipart'])) {
        return test()->json($request['method'], $uri, $request['json'] ?? [], $headers);
    }

    $data = [];

    foreach ($request['multipart'] as $part) {
        $key = preg_replace('/\[([^\]]*)\]/', '.$1', $part['name']);

        Arr::set($data, $key, isset($part['file'])
            ? new UploadedFile($part['file'], basename($part['file']), $part['type'], null, true)
            : $part['contents']);
    }

    expect($request['method'])->toBe('POST');

    return test()->post($uri, $data, $headers);
}

/**
 * A file the skill would send, in the scratch folder the script runs in.
 */
function scratchFile(string $name, ?string $contents = null): string
{
    $path = test()->dir.'/'.$name;

    // The fake image's temporary file lives only as long as the object does.
    $image = $contents === null ? UploadedFile::fake()->image($name, 40, 30) : null;

    File::put($path, $image?->get() ?? (string) $contents);

    return $name;
}

/**
 * A ready task, claimed through the script's own `claim` request: the
 * task and the run's ID. Every run command starts here, so each also
 * proves the claim.
 *
 * @return array{0: CodeTask, 1: string}
 */
function claimedTask(): array
{
    $task = CodeTask::factory()->ready()->create();
    $runId = throughDonna(scriptRequest('donna-run', ['claim', (string) $task->id], ['CLAUDE_CODE_REMOTE_SESSION_ID' => 'cse_01Contract']))
        ->assertOk()
        // What /donna-run:build reads from the claim.
        ->assertJsonStructure(['run_id', 'data' => ['id', 'title', 'tier', 'risk', 'status', 'repository' => ['full_name'], 'spec', 'files', 'pull_request']])
        ->json('run_id');

    return [$task->refresh(), $runId];
}

it('accepts every request the plugins\' script sends', function (Closure $send, CodeTaskStatus $status) {
    [$response, $task] = $send();

    $response->assertSuccessful();

    expect($task->refresh()->status)->toBe($status);
})->with([
    // /donna-run:build
    'next' => [function () {
        $task = CodeTask::factory()->ready()->create();

        return [throughDonna(scriptRequest('donna-run', ['next']))->assertJsonPath('data.id', $task->id), $task];
    }, CodeTaskStatus::Ready],
    // The holding run passes its hold check; one that no longer holds the task gets 409 (PluginsApiTest).
    'get, as the hold check' => [function () {
        [$task, $runId] = claimedTask();

        return [throughDonna(scriptRequest('donna-run', ['--run', $runId, 'get', (string) $task->id])), $task];
    }, CodeTaskStatus::Building],
    'pull-request' => [function () {
        [$task, $runId] = claimedTask();

        return [throughDonna(scriptRequest('donna-run', ['--run', $runId, 'pull-request', (string) $task->id, '--number', '51', '--url', 'https://github.com/joshevensen/fibermade-app/pull/51'])), $task];
    }, CodeTaskStatus::Building],
    'files-post, the run\'s results' => [function () {
        [$task, $runId] = claimedTask();
        $shot = scratchFile('home--empty--1280.png');

        $response = throughDonna(scriptRequest('donna-run', ['--run', $runId, 'files-post', (string) $task->id, '--result', $shot]));
        expect($task->files()->sole()->kind)->toBe(CodeTaskFileKind::Result);

        return [$response, $task];
    }, CodeTaskStatus::Building],
    'blocked' => [function () {
        [$task, $runId] = claimedTask();
        $question = scratchFile('question.md', "<!-- donna:question -->\n**Soft-delete or hard-delete?**\n");

        $response = throughDonna(scriptRequest('donna-run', ['--run', $runId, 'blocked', (string) $task->id, '--question-file', $question]));
        // The run's marker is for GitHub; Josh's push shows only the question.
        expect($task->refresh()->question)->toBe('**Soft-delete or hard-delete?**');

        return [$response, $task];
    }, CodeTaskStatus::Blocked],
    'ready' => [function () {
        [$task, $runId] = claimedTask();

        return [throughDonna(scriptRequest('donna-run', ['--run', $runId, 'ready', (string) $task->id])), $task];
    }, CodeTaskStatus::Building],

    // /donna:mockup and /donna:update
    'get' => [function () {
        $task = CodeTask::factory()->draft()->create();

        return [throughDonna(scriptRequest('donna', ['get', (string) $task->id]))->assertJsonPath('data.id', $task->id), $task];
    }, CodeTaskStatus::Draft],
    'files-post, a mockup' => [function () {
        $task = CodeTask::factory()->draft()->create();
        $arguments = ['files-post', (string) $task->id,
            '--page', scratchFile('home.html', '<!doctype html><html><body><h1>Home</h1></body></html>'),
            '--screenshot', scratchFile('home--empty--1280.png'),
            '--note', scratchFile('note.md', 'Added an empty state.')];

        $response = throughDonna(scriptRequest('donna', $arguments));
        expect($task->files()->pluck('kind')->map->value->sort()->values()->all())->toBe(['mockup', 'note', 'screenshot']);

        return [$response, $task];
    }, CodeTaskStatus::Draft],
    'file-get' => [function () {
        $task = CodeTask::factory()->draft()->create();
        throughDonna(scriptRequest('donna', ['files-post', (string) $task->id, '--page', scratchFile('home.html', '<!doctype html><p>Home</p>')]))->assertOk();
        // What /donna:mockup reads to pick up the pages Donna holds.
        throughDonna(scriptRequest('donna', ['get', (string) $task->id]))
            ->assertJsonStructure(['data' => ['spec', 'repository' => ['full_name'], 'files' => [['id', 'kind', 'name', 'url']]]]);

        return [throughDonna(scriptRequest('donna', ['file-get', (string) $task->id, (string) $task->files()->sole()->file_id, 'home.html'])), $task];
    }, CodeTaskStatus::Draft],
]);

// phase-6.1.md: the claim builds the session's URL only from a cloud session's ID; without one it
// still claims, and Donna stores no URL.
it('claims with the session the run is in', function (array $env, string $sessionId, ?string $sessionUrl) {
    $task = CodeTask::factory()->ready()->create();

    throughDonna(scriptRequest('donna-run', ['claim', (string) $task->id], $env))->assertOk();

    expect($task->refresh())->session_id->toBe($sessionId)->session_url->toBe($sessionUrl);
})->with([
    'a cloud session' => [['CLAUDE_CODE_REMOTE_SESSION_ID' => 'cse_01Abc', 'CLAUDE_CODE_SESSION_ID' => 'local'], 'cse_01Abc', 'https://claude.ai/code/session_01Abc'],
    'no cloud session' => [['CLAUDE_CODE_SESSION_ID' => 'a1b2c3'], 'a1b2c3', null],
]);

it('keeps one copy of the script in both plugins', function () {
    expect(File::get(base_path('plugins/donna-run/scripts/donna')))->toBe(File::get(base_path('plugins/donna/scripts/donna')))
        ->and(is_executable(base_path('plugins/donna/scripts/donna')))->toBeTrue()
        ->and(is_executable(base_path('plugins/donna-run/scripts/donna')))->toBeTrue();
});
