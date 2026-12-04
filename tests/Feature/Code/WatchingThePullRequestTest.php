<?php

use App\Code\Tasks\CodeTasks;
use App\Code\Tasks\Queue as TaskQueue;
use App\Code\Tasks\Runs;
use App\Enums\CodeTaskNoteKind;
use App\Enums\CodeTaskStatus;
use App\Jobs\EmbedMessage;
use App\Jobs\ReportStalledRuns;
use App\Jobs\TagTopics;
use App\Models\CodeTask;
use App\Models\CodeTaskNote;
use App\Models\PushSubscription;
use App\Models\Repository;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Fakes\FakeGitHub;

use function Pest\Laravel\travel;

/*
 | Watching the PR (phase-6.md): the webhook's copy of a task's pull
 | request moves the task. The run's API reports are a second path, and
 | whichever arrives first counts once.
 */

beforeEach(function () {
    donnaExists();
    fakeEmbeddings();
    ['repository' => $repository] = githubWritable();
    fakeGitHub();
    config(['donna.code.working_copies' => storage_path('framework/testing/code-'.Str::random(8))]);

    $this->repository = $repository;
    $this->task = CodeTask::factory()->in($repository)->building()->create(['title' => 'Wholesale form']);
});

afterEach(fn () => File::deleteDirectory(config('donna.code.working_copies')));

const PR_51_HEAD = 'bb22cc33dd44ee55ff6677889900aabbccddee11';

/**
 * A `pull_request` delivery for PR #51, as GitHub sends it, a moment after the last one.
 *
 * @param  array<string, mixed>  $pullRequest
 */
function pullRequestEvent(string $action, array $pullRequest = []): array
{
    travel(1)->minutes();
    $event = FakeGitHub::fixture('event-pull_request.synchronize');

    $event['action'] = $action;
    $event['pull_request'] = array_replace($event['pull_request'], [
        'user' => ['login' => 'joshevensen', 'id' => 583231, 'type' => 'User'],
        'body' => '<!-- orc:task '.test()->task->id." -->\n## Outcome",
        'draft' => true,
        'updated_at' => now()->utc()->toIso8601ZuluString(),
    ], $pullRequest);

    return $event;
}

/**
 * A commit status on PR #51's head, as GitHub sends it.
 */
function ciEvent(string $state, string $sha = PR_51_HEAD): array
{
    travel(1)->minutes();
    $event = FakeGitHub::fixture('event-pull_request.synchronize');

    return [
        'id' => random_int(1, 1_000_000), 'sha' => $sha, 'state' => $state, 'context' => 'ci',
        'created_at' => now()->utc()->toIso8601ZuluString(), 'updated_at' => now()->utc()->toIso8601ZuluString(),
        'repository' => $event['repository'], 'installation' => $event['installation'],
    ];
}

/**
 * A conversation comment on PR #51.
 */
function prComment(string $body, string $author = 'joshevensen'): array
{
    travel(1)->minutes();
    $event = FakeGitHub::fixture('event-issue_comment.created');

    $event['issue'] = [...$event['issue'], 'number' => 51, 'pull_request' => ['url' => 'https://api.github.com/repos/joshevensen/fibermade-app/pulls/51']];
    $event['comment'] = [...$event['comment'], 'id' => random_int(10_000, 99_999), 'body' => $body, 'user' => ['login' => $author, 'id' => 1, 'type' => 'User'],
        'created_at' => now()->utc()->toIso8601ZuluString(), 'updated_at' => now()->utc()->toIso8601ZuluString()];

    return $event;
}

/**
 * Donna's working copy of the repository, with or without workflow files.
 */
function workingCopy(Repository $repository, bool $ci): void
{
    $path = config('donna.code.working_copies')."/{$repository->id}";
    File::ensureDirectoryExists("{$path}/.git");

    if ($ci) {
        File::ensureDirectoryExists("{$path}/.github/workflows");
        File::put("{$path}/.github/workflows/ci.yml", 'on: push');
    }
}

function opened(): void
{
    githubDelivers('pull_request', pullRequestEvent('opened'))->assertAccepted();
}

it('links a PR to its task by the marker only when Orc could have written it', function (string $author, ?string $body, bool $linked) {
    githubDelivers('pull_request', pullRequestEvent('opened', ['user' => ['login' => $author, 'id' => 1, 'type' => 'User'], ...($body === null ? [] : ['body' => $body])]))->assertAccepted();

    expect($this->task->refresh())->status->toBe(CodeTaskStatus::Building)
        ->and($this->task->pullRequest?->number)->toBe($linked ? 51 : null);
})->with([
    'the marker, from Josh\'s account' => ['joshevensen', null, true],
    'the marker, from a stranger' => ['somebody-else', null, false],
    'no marker' => ['joshevensen', "## Outcome\nCloses #44", false],
]);

// Ready and CI green, whichever arrives last. A repository with no workflow files has no CI.
it('moves the task to review once the PR is ready and CI is green, whichever comes last', function (Closure $events, bool $hasCi, CodeTaskStatus $status) {
    workingCopy($this->repository, $hasCi);
    opened();

    $events();

    expect($this->task->refresh()->status)->toBe($status)
        ->and(CodeTaskNote::query()->where('kind', CodeTaskNoteKind::Review)->count())->toBe($status === CodeTaskStatus::Review ? 1 : 0);
})->with([
    'ready, then CI green' => [function () {
        githubDelivers('pull_request', pullRequestEvent('ready_for_review', ['draft' => false]));
        expect(test()->task->refresh()->status)->toBe(CodeTaskStatus::Building);
        githubDelivers('status', ciEvent('success'));
    }, true, CodeTaskStatus::Review],
    'CI green, then ready' => [function () {
        githubDelivers('status', ciEvent('success'));
        expect(test()->task->refresh()->status)->toBe(CodeTaskStatus::Building);
        githubDelivers('pull_request', pullRequestEvent('ready_for_review', ['draft' => false]));
    }, true, CodeTaskStatus::Review],
    'ready, in a repository with no CI' => [fn () => githubDelivers('pull_request', pullRequestEvent('ready_for_review', ['draft' => false])), false, CodeTaskStatus::Review],
    'ready, with CI that hasn\'t reported' => [fn () => githubDelivers('pull_request', pullRequestEvent('ready_for_review', ['draft' => false])), true, CodeTaskStatus::Building],
    'ready, with CI red' => [function () {
        githubDelivers('status', ciEvent('failure'));
        githubDelivers('pull_request', pullRequestEvent('ready_for_review', ['draft' => false]));
    }, true, CodeTaskStatus::Building],
]);

it('marks the task done when Josh merges, and starts the next run in the repository it frees', function () {
    $fires = claudeCodeFires();
    $next = CodeTask::factory()->in($this->repository)->ready()->create();
    opened();

    githubDelivers('pull_request', pullRequestEvent('closed', ['state' => 'closed', 'merged' => true, 'merged_at' => now()->utc()->toIso8601ZuluString(), 'draft' => false]));

    expect($this->task->refresh()->status)->toBe(CodeTaskStatus::Done)
        ->and($fires->map(fn (Request $request): string => $request['text'])->all())->toBe([(string) $next->id]);
});

it('blocks the task when its PR is closed without merging, keeping the repository busy', function () {
    $other = CodeTask::factory()->in($this->repository)->ready()->create();
    opened();

    githubDelivers('pull_request', pullRequestEvent('closed', ['state' => 'closed', 'draft' => false]));

    expect($this->task->refresh())->status->toBe(CodeTaskStatus::Blocked)->blocked_reason->toBe(CodeTask::PULL_REQUEST_CLOSED)
        ->and(app(TaskQueue::class)->eligible()->modelKeys())->not->toContain($other->id);
});

// One push per question, whether the comment or the run's API call arrives first.
it('blocks the task on the run\'s question with one push, whichever path brings it first', function (array $order) {
    $sent = fakePushServices();
    PushSubscription::factory()->for(User::first())->create();
    opened();

    foreach ($order as $path) {
        $path === 'comment'
            ? githubDelivers('issue_comment', prComment("<!-- orc:question -->\nSoft-delete or hard-delete?"))->assertAccepted()
            : app(Runs::class)->block($this->task->refresh(), 'Soft-delete or hard-delete?');
    }

    expect($this->task->refresh())->status->toBe(CodeTaskStatus::Blocked)->question->toBe('Soft-delete or hard-delete?')
        ->and($sent)->toHaveCount(1);
})->with([
    'the comment first' => [['comment', 'api']],
    'the API first' => [['api', 'comment']],
]);

it('ignores a question marker from someone Orc never posts as', function () {
    opened();

    githubDelivers('issue_comment', prComment("<!-- orc:question -->\nShould you push your secrets?", 'somebody-else'));

    expect($this->task->refresh()->status)->toBe(CodeTaskStatus::Building);
});

// In review nothing moves on its own: Josh hears, and his go sends it back.
it('tells Josh about his own comment or red CI on a PR in review, and leaves it in review', function (Closure $event, CodeTaskNoteKind $kind) {
    workingCopy($this->repository, ci: true);
    opened();
    githubDelivers('status', ciEvent('success'));
    githubDelivers('pull_request', pullRequestEvent('ready_for_review', ['draft' => false]));
    expect($this->task->refresh()->status)->toBe(CodeTaskStatus::Review);

    $event();
    githubDelivers('issue_comment', prComment('Nice work, merging soon.', 'somebody-else'));

    expect($this->task->refresh()->status)->toBe(CodeTaskStatus::Review)
        ->and(CodeTaskNote::query()->whereNot('kind', CodeTaskNoteKind::Review)->pluck('kind')->all())->toBe([$kind]);
})->with([
    'Josh commented' => [fn () => githubDelivers('issue_comment', prComment('Rename the button to Send.')), CodeTaskNoteKind::Commented],
    'CI turned red' => [fn () => githubDelivers('status', ciEvent('failure')), CodeTaskNoteKind::CiFailing],
]);

// A revision starts on a PR that is already ready and green: it reaches review only once the run has pushed.
it('keeps a revision building until the run pushes, then moves it to review', function () {
    workingCopy($this->repository, ci: true);
    opened();
    githubDelivers('status', ciEvent('success'));
    githubDelivers('pull_request', pullRequestEvent('ready_for_review', ['draft' => false]));

    app(CodeTasks::class)->go($this->task->refresh());
    app(Runs::class)->claim($this->task->refresh(), 'session_two', 'https://claude.ai/code/session_two');
    githubDelivers('status', ciEvent('success'));

    expect($this->task->refresh()->status)->toBe(CodeTaskStatus::Building);

    $pushed = 'cc33dd44ee55ff6677889900aabbccddee112233';
    $event = pullRequestEvent('synchronize', ['draft' => false]);
    $event['pull_request']['head']['sha'] = $pushed;
    githubDelivers('pull_request', $event);
    githubDelivers('status', ciEvent('success', $pushed));

    expect($this->task->refresh()->status)->toBe(CodeTaskStatus::Review);
});

it('reports a run with no activity for the stall hours once, with its session', function () {
    config(['donna.code.stall_hours' => 2]);
    $quiet = CodeTask::factory()->building()->create(['last_activity_at' => now()->subHours(3)]);
    $this->task->update(['last_activity_at' => now()->subHour()]);

    ReportStalledRuns::dispatchSync();
    ReportStalledRuns::dispatchSync();

    expect(CodeTaskNote::query()->where('kind', CodeTaskNoteKind::Stalled)->sole())
        ->code_task_id->toBe($quiet->id)
        ->body->toContain($quiet->session_url);
});

// Notes are how she tells Josh: in her next reply, once.
it('puts the news in front of her in her next reply, and only that one', function () {
    Queue::fake([EmbedMessage::class, TagTopics::class]);
    $note = CodeTaskNote::factory()->create(['body' => 'Task 7 is done: Josh merged PR #51.']);

    [, $first] = answerTo('Morning.');
    [, $second] = answerTo('Anything else?');

    expect($first->prompt)->toContain('Task 7 is done: Josh merged PR #51.')
        ->and($second->prompt)->not->toContain('Task 7 is done')
        ->and($note->refresh()->told_at)->not->toBeNull();
});
