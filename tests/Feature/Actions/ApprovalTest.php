<?php

use App\Ai\Agents\Donna;
use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Integrations\GitHub\Jobs\CatchUp;
use App\Jobs\EmbedMessage;
use App\Jobs\GenerateReply;
use App\Jobs\TagTopics;
use App\Models\Action;
use App\Models\Credential;
use App\Models\Issue;
use App\Models\PushSubscription;
use App\Models\Repository;
use App\Models\User;
use Database\Factories\IntegrationFactory;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Responses\Data\ToolCall;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;

const STUDIO_TWO = ['repository' => 'fibermade-app', 'number' => 42, 'body' => 'Studio two goes first.'];

beforeEach(function () {
    donnaExists();
    fakeEmbeddings();
});

// Story: nothing reaches GitHub until I tap Approve.
it('leaves a proposed comment waiting and sends GitHub nothing, then posts the stored words once on Josh\'s tap', function () {
    githubWritable();
    $github = fakeGitHub()->acceptsWrites();

    [$told] = donnaCalls([['github_comment', STUDIO_TWO]], said: 'Tell #42 that studio two goes first.');

    $action = Action::query()->sole();

    expect($action)->status->toBe(ActionStatus::Pending)->autonomous->toBeFalse()
        ->and($told)->toContain('Waiting for Josh\'s approval')
        ->and($github->written())->toBe([]);

    // The card under her reply shows exactly what will be posted.
    actingAs(User::first());
    getJson("/api/v1/messages/{$action->message_id}")->assertOk()->assertJsonPath('data.approvals.0', fn (array $card): bool => $card['id'] === $action->id
        && $card['status'] === 'pending'
        && $card['summary'] === 'Comment on fibermade-app #42'
        && $card['text'] === 'Studio two goes first.'
        && $card['subject'] === "Migrate a Shopify store's products and stock");

    joshTaps($action)->assertOk()->assertJsonPath('data.status', 'executed')->assertJsonPath('data.url', 'https://github.com/joshevensen/fibermade-app/issues/42#issuecomment-99');

    // A second tap returns the same result and runs nothing.
    joshTaps($action)->assertOk()->assertJsonPath('data.status', 'executed');

    expect($github->written())->toBe([['POST', '/repos/joshevensen/fibermade-app/issues/42/comments', ['body' => 'Studio two goes first.']]])
        ->and($action->refresh())->status->toBe(ActionStatus::Executed)->autonomous->toBeFalse()->executed_at->not->toBeNull();
});

// An approval is its payload: a new wording is a new action that replaces the old.
it('replaces a draft Josh asked to have changed, and refuses a tap on the old one', function () {
    githubWritable();
    $github = fakeGitHub()->acceptsWrites();

    donnaCalls([['github_comment', [...STUDIO_TWO, 'body' => 'Studio two goes first. Their export has 180 products.']]]);
    $first = Action::query()->sole();

    donnaCalls([['github_comment', [...STUDIO_TWO, 'replaces' => $first->id]]], said: 'Shorter.');
    $second = Action::query()->latest('id')->first();

    expect($first->refresh()->status)->toBe(ActionStatus::Superseded)
        ->and($second)->status->toBe(ActionStatus::Pending)->supersedes_id->toBe($first->id);

    joshTaps($first)->assertOk()->assertJsonPath('data.status', 'superseded');

    expect($github->written())->toBe([]);
});

// She can't approve for me: only my tap in the app can.
it('gives her no tool that can approve, and turns away a tap that isn\'t signed in', function () {
    $action = Action::factory()->create();

    $callers = collect(glob(app_path('Ai/**/*.php')) ?: [])
        ->merge(glob(app_path('Ai/*/*/*.php')) ?: [])
        ->filter(fn (string $file): bool => preg_match('/->(approve|declineAll)\(/', file_get_contents($file)) === 1);

    expect($callers->all())->toBe([]);

    postJson("/api/v1/actions/{$action->id}/approve")->assertUnauthorized();

    expect($action->refresh()->status)->toBe(ActionStatus::Pending);
});

it('drops what Josh declines, and a later tap on Approve runs nothing', function () {
    githubWritable();
    $github = fakeGitHub()->acceptsWrites();
    donnaCalls([['github_comment', STUDIO_TWO]]);
    $action = Action::query()->sole();

    joshTaps($action, 'decline')->assertOk()->assertJsonPath('data.status', 'declined');
    joshTaps($action)->assertOk()->assertJsonPath('data.status', 'declined');

    expect($github->written())->toBe([]);
});

// Story: if approvals pile up, I type /decline and everything waiting is declined at once.
it('declines everything that is waiting on /decline, and changes nothing else', function () {
    $user = User::first();
    Action::factory()->count(3)->create();
    $posted = Action::factory()->approved()->create();
    $earlier = Action::factory()->declined()->create(['decided_at' => now()->subDay()]);

    actingAs($user)->postJson('/api/v1/actions/decline')->assertOk()->assertExactJson(['declined' => 3]);

    expect(Action::query()->pending()->count())->toBe(0)
        ->and(Action::where('status', ActionStatus::Declined)->count())->toBe(4)
        ->and($posted->refresh()->status)->toBe(ActionStatus::Executed)
        ->and($earlier->refresh()->decided_at->isYesterday())->toBeTrue();
});

// Sent at most once: when the answer is lost nobody knows whether it was posted, so it is never retried.
it('ends as failed and unknown when GitHub\'s answer is lost, and never sends it again', function () {
    githubWritable();
    $github = fakeGitHub()->respond('/repos/joshevensen/fibermade-app/issues/42/comments', fn () => throw new ConnectionException('Operation timed out'));
    donnaCalls([['github_comment', STUDIO_TWO]]);
    $action = Action::query()->sole();

    joshTaps($action)->assertOk()->assertJsonPath('data.status', 'failed')->assertJsonPath('data.error', 'Unknown whether it was posted: check GitHub. I won\'t send it again.');
    joshTaps($action)->assertOk()->assertJsonPath('data.status', 'failed');

    expect($github->requested('*/issues/42/comments'))->toHaveCount(1);
});

it('settles an action that died while it was running as unknown in the hourly catch-up, and never sends it', function () {
    githubWritable();
    $github = fakeGitHub()->acceptsWrites();
    Queue::fake();
    $stuck = Action::factory()->create(['status' => ActionStatus::Executing, 'decided_at' => now()->subMinutes(11)]);
    $running = Action::factory()->create(['status' => ActionStatus::Executing, 'decided_at' => now()->subMinutes(2)]);

    app()->call([new CatchUp, 'handle']);

    expect($stuck->refresh())->status->toBe(ActionStatus::Failed)->error->toStartWith('Unknown whether it was posted')
        ->and($running->refresh()->status)->toBe(ActionStatus::Executing);

    joshTaps($stuck)->assertOk()->assertJsonPath('data.status', 'failed');

    expect($github->written())->toBe([]);
});

// Story: if what I approve has gone stale, the card says so in plain words and nothing breaks.
it('fails with a plain reason, and no stack trace, when an approved action can\'t be done', function (Closure $given, string $reason, int $sent) {
    ['issue' => $issue] = githubWritable();
    $github = fakeGitHub()->acceptsWrites();
    donnaCalls([['github_comment', STUDIO_TWO]]);
    $given($github, $issue);

    joshTaps(Action::query()->sole())->assertOk()->assertJsonPath('data.status', 'failed')->assertJsonPath('data.error', fn (string $error): bool => str_contains($error, $reason));

    expect($github->written())->toHaveCount($sent);
})->with([
    'the issue was deleted' => [fn ($github, Issue $issue) => $issue->update(['removed_at' => now()]), '#42 no longer exists on GitHub.', 0],
    'the repo was archived' => [fn ($github, Issue $issue) => $issue->repository->update(['archived_at' => now()]), 'archived or no longer one I can see', 0],
    'GitHub says it is gone' => [fn ($github) => $github->respond('/repos/*/*/issues/42/comments', ['message' => 'Not Found'], 404), 'It no longer exists on GitHub.', 1],
    'write access was never approved' => [fn ($github) => $github->respond('/repos/*/*/issues/42/comments', ['message' => 'Resource not accessible by integration'], 403), 'GitHub hasn\'t given Donna\'s App write access on joshevensen yet', 1],
    'GitHub refuses the text' => [fn ($github) => $github->respond('/repos/*/*/issues/42/comments', ['message' => 'Validation Failed', 'errors' => [['resource' => 'IssueComment', 'field' => 'body', 'code' => 'custom', 'message' => 'body is too long (maximum is 65536 characters)']]], 422), 'GitHub refused it: Validation Failed. body is too long', 1],
    'GitHub is having a bad day' => [fn ($github) => $github->respond('/repos/*/*/issues/42/comments', ['message' => 'Bad Gateway'], 502), 'GitHub answered with a 502', 1],
]);

// Story: if GitHub hasn't been given write access yet, she says so before proposing anything, and says how to fix it.
it('proposes nothing where GitHub hasn\'t let the App write, and says how to fix it', function () {
    githubConnected();
    Repository::factory()->named('fibermade-app')->has(Issue::factory()->state(['number' => 42]))->create();
    $github = fakeGitHub()->respond('/app/installations/1001', fakeGitHub()::fixture('installations')[0]);

    [$told] = donnaCalls([['github_comment', STUDIO_TWO]]);

    expect($told)->toContain('Nothing was proposed')->toContain('Accept its new permissions')
        ->and(Action::count())->toBe(0)
        ->and($github->written())->toBe([]);
});

// At most 20 can wait, so text she reads can't bury the real ones.
it('refuses a proposal once twenty approvals are waiting', function () {
    githubWritable();
    fakeGitHub();
    Action::factory()->count(20)->create();

    [$told] = donnaCalls([['github_comment', STUDIO_TWO]]);

    expect($told)->toContain('20 approvals are already waiting')->toContain('/decline')
        ->and(Action::count())->toBe(20);
});

// A retried reply proposes the same thing again; it is the same proposal, not a second card.
it('does not propose a second time when the reply it was proposed in is written again', function () {
    githubWritable();
    fakeGitHub();
    Queue::fake([EmbedMessage::class, TagTopics::class]);
    $reply = pendingReplyTo('Tell #42 that studio two goes first.');
    $comment = new ToolCall('call_1', 'github_comment', STUDIO_TWO);

    Donna::fake([$comment, '']);
    expect(fn () => app()->call([new GenerateReply($reply), 'handle']))->toThrow(RuntimeException::class, 'empty reply');

    Donna::fake([$comment, 'Here is what I would post.']);
    GenerateReply::dispatchSync($reply->refresh());

    expect(Action::query()->sole()->status)->toBe(ActionStatus::Pending);
});

it('takes a failed reply\'s cards with it, without counting them as declined', function () {
    githubWritable();
    fakeGitHub();
    Queue::fake([EmbedMessage::class, TagTopics::class]);
    $reply = pendingReplyTo('Tell #42 that studio two goes first.');
    Donna::fake([new ToolCall('call_1', 'github_comment', STUDIO_TWO), '']);
    rescue(fn () => app()->call([new GenerateReply($reply), 'handle']), report: false);

    (new GenerateReply($reply))->failed(new RuntimeException('Out of retries.'));

    expect(Action::query()->sole())->status->toBe(ActionStatus::Failed)->error->toContain('never shown');
});

// Security: a silent change can be audited later, because every action records whether its reply read outside text.
it('marks an action from a reply that read GitHub text, and not one from a reply that didn\'t', function () {
    githubWritable();
    fakeGitHub();

    donnaCalls([['save_person', ['name' => 'Sarah']]]);
    donnaCalls([['read_issue', ['repository' => 'fibermade-app', 'number' => 42]], ['save_person', ['name' => 'Sam']]]);

    expect(Action::orderBy('id')->pluck('read_outside_text')->all())->toBe([false, true]);
});

// Credentials stay out of `actions`: not in payload, result or error.
it('never writes a credential or a token into an action', function () {
    githubWritable();
    fakeGitHub()->acceptsWrites()->respond('/repos/*/*/issues/42/comments', ['message' => 'Bad credentials'], 401);
    donnaCalls([['github_comment', STUDIO_TWO]]);

    joshTaps(Action::query()->sole())->assertOk();

    $logged = json_encode(Action::all()->map->getAttributes());

    expect($logged)->not->toContain('ghs_installation_token')
        ->not->toContain('webhook-secret')
        ->not->toContain(substr(IntegrationFactory::privateKey(), 40, 40))
        ->and(Credential::count())->toBe(3);
});

// Story: a push notification says an approval is waiting.
it('starts the push for a reply that carries an approval with what needs approving', function () {
    PushSubscription::factory()->for(User::first())->create();
    $sent = fakePushServices();
    githubWritable();
    fakeGitHub();

    donnaCalls([['github_comment', STUDIO_TWO]]);

    expect($sent->sole()['payload']['body'])->toBe('Approval needed: Comment on fibermade-app #42');
});

// What she is told each turn: the approvals still waiting, and what Josh declined recently.
it('tells her what is waiting on Josh and what he declined lately', function () {
    $waiting = Action::factory()->create(['summary' => 'Comment on fibermade-app #42']);
    Action::factory()->declined()->create(['summary' => 'New issue in donna: Dark mode', 'payload' => ['title' => 'Dark mode', 'body' => 'Add a light theme too.']]);
    Action::factory()->declined()->create(['summary' => 'Comment on donna #3', 'decided_at' => now()->subDays(30)]);

    Queue::fake([EmbedMessage::class, TagTopics::class]);

    [, $context] = answerTo('Anything waiting on me?');

    expect($context->prompt)
        ->toContain("Action #{$waiting->id} waits for his tap")
        ->toContain('Comment on fibermade-app #42')
        ->toContain('He declined on')->toContain('New issue in donna: Dark mode')
        ->not->toContain('Comment on donna #3');
});

// Story: "What did you do today?" gets an answer from the log.
it('answers what she did from the log, saying how each thing came to happen', function () {
    travel(-1)->days();
    Action::factory()->approved()->create(['summary' => 'Comment on donna #1']);
    travel(1)->days();
    Action::factory()->approved()->create(['summary' => 'Comment on fibermade-app #42', 'result' => ['url' => 'https://github.com/x/y/issues/42#issuecomment-1']]);
    Action::factory()->create(['summary' => 'Add label ready to fibermade-app #42', 'type' => ActionType::GitHubLabel]);

    [$told] = donnaCalls([['action_log', []]], said: 'What did you do today?');

    expect($told)->toContain('Comment on fibermade-app #42 (Josh approved it) https://github.com/x/y/issues/42#issuecomment-1')
        ->toContain('Add label ready to fibermade-app #42 (waiting for Josh\'s tap)')
        ->not->toContain('donna #1');
});
