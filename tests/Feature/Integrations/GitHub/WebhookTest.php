<?php

use App\Code\SourceIndexer;
use App\Enums\CiResult;
use App\Enums\CommentKind;
use App\Enums\IntegrationStatus;
use App\Integrations\GitHub\Jobs\ApplyWebhook;
use App\Integrations\GitHub\Jobs\SyncInstallation;
use App\Models\Check;
use App\Models\Comment;
use App\Models\Integration;
use App\Models\Issue;
use App\Models\Milestone;
use App\Models\PullRequest;
use App\Models\Repository;
use App\Models\WebhookDelivery;
use Illuminate\Support\Facades\Queue;
use Tests\Fakes\FakeGitHub;

beforeEach(function () {
    fakeEmbeddings();
});

/**
 * fibermade-app as a backfill leaves it, without going through GitHub.
 */
function fibermadeApp(): Repository
{
    return Repository::factory()->named('fibermade-app')->create(['external_id' => '880001']);
}

// The signature is what turns strangers away: nothing of an unsigned request is kept.
it('refuses a delivery whose signature is wrong or missing, and stores nothing', function (?string $secret) {
    Queue::fake();
    githubConnected();

    $response = $secret === null
        ? $this->postJson('/api/webhooks/github', FakeGitHub::fixture('event-issues.closed'), ['X-GitHub-Event' => 'issues', 'X-GitHub-Delivery' => 'abc'])
        : githubDelivers('issues', 'issues.closed', secret: $secret);

    $response->assertUnauthorized();

    expect(WebhookDelivery::count())->toBe(0);
    Queue::assertNothingPushed();
})->with([
    'signed with another secret' => 'not-the-secret',
    'not signed at all' => null,
]);

it('refuses every delivery until GitHub has been connected', function () {
    githubDelivers('issues', 'issues.closed')->assertUnauthorized();
});

// GitHub's "Redeliver" must always be safe.
it('applies a delivery once, however many times it arrives', function () {
    Queue::fake();
    githubConnected();

    githubDelivers('issues', 'issues.closed', deliveryId: 'delivery-1')->assertAccepted();
    githubDelivers('issues', 'issues.closed', deliveryId: 'delivery-1')->assertAccepted();

    expect(WebhookDelivery::query()->where('external_id', 'delivery-1')->count())->toBe(1);
    Queue::assertPushed(ApplyWebhook::class, 1);
});

// Anyone can install a public App. What keeps a stranger's repos out is the list of accounts.
it('drops an event from an installation Donna does not accept, storing nothing of it', function () {
    Queue::fake();
    githubConnected();
    $payload = [...FakeGitHub::fixture('event-issues.closed'), 'installation' => ['id' => 2002]];

    githubDelivers('issues', $payload)->assertAccepted();

    expect(WebhookDelivery::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('notes a stranger\'s installation as ignored and never reads it', function () {
    Queue::fake();
    $integration = githubConnected();
    $payload = FakeGitHub::fixture('event-installation.created');
    $payload['installation']['id'] = 2002;
    $payload['installation']['account']['login'] = 'somebody-else';

    githubDelivers('installation', $payload)->assertAccepted();

    expect($integration->refresh()->settings['installations']['2002'])->toEqual(['account' => 'somebody-else', 'status' => 'ignored'])
        ->and(WebhookDelivery::count())->toBe(0);
    Queue::assertNothingPushed();
});

// Story: installing the App on his account is all Josh does; the first sync starts by itself.
it('starts the backfill when the App is installed on an account Donna accepts', function () {
    Queue::fake([SyncInstallation::class]);
    Integration::factory()->withCredentials()->create();

    githubDelivers('installation', 'installation.created')->assertAccepted();

    Queue::assertPushed(SyncInstallation::class, fn (SyncInstallation $job): bool => $job->installationId === 1001 && $job->full);
});

// GitHub doesn't promise delivery order: a late "opened" must not undo a newer "closed".
it('ignores an event older than what is already stored', function () {
    githubConnected();
    fakeGitHub();
    fibermadeApp();

    githubDelivers('issues', 'issues.closed')->assertAccepted();
    githubDelivers('issues', 'issues.opened')->assertAccepted();

    expect(Issue::query()->where('number', 42)->sole())
        ->isOpen()->toBeFalse()
        ->closed_at->not->toBeNull()
        // Both were recorded as handled; only one changed anything.
        ->and(WebhookDelivery::query()->whereNotNull('processed_at')->count())->toBe(2);
});

// Story: something deleted on GitHub is gone from what she knows and cites.
it('marks a deleted issue and a deleted comment removed, and drops their chunks', function () {
    githubConnected();
    fakeGitHub();
    $app = fibermadeApp();
    $deleted = Issue::factory()->for($app)->create(['number' => 44, 'external_id' => '5500044']);
    $kept = Issue::factory()->for($app)->create(['number' => 42, 'external_id' => '5500042']);
    $comment = Comment::factory()->on($kept)->create(['external_id' => '9001']);
    app(SourceIndexer::class)->sync($deleted);
    app(SourceIndexer::class)->sync($comment);

    githubDelivers('issues', 'issues.deleted')->assertAccepted();
    githubDelivers('issue_comment', 'issue_comment.deleted')->assertAccepted();

    expect($deleted->refresh()->removed_at)->not->toBeNull()
        ->and($deleted->chunks()->count())->toBe(0)
        ->and($comment->refresh()->removed_at)->not->toBeNull()
        ->and($comment->chunks()->count())->toBe(0)
        ->and($kept->refresh()->removed_at)->toBeNull();
});

// A deletion never changes updated_at, so only this keeps a late event from bringing the deleted thing back.
it('keeps a deleted issue and a deleted comment deleted when an older event for them arrives late', function () {
    githubConnected();
    fakeGitHub();
    $app = fibermadeApp();
    $issue = Issue::factory()->for($app)->create(['number' => 44, 'external_id' => '5500044', 'external_updated_at' => '2026-11-20 10:00:00']);
    $kept = Issue::factory()->for($app)->create(['number' => 42, 'external_id' => '5500042']);
    $comment = Comment::factory()->on($kept)->create(['external_id' => '9001', 'external_updated_at' => '2026-11-20 10:00:00']);

    githubDelivers('issues', 'issues.deleted')->assertAccepted();
    githubDelivers('issue_comment', 'issue_comment.deleted')->assertAccepted();

    // Both were sent before the deletions and arrive after them.
    githubDelivers('issues', [...FakeGitHub::fixture('event-issues.deleted'), 'action' => 'labeled'])->assertAccepted();
    githubDelivers('issue_comment', [...FakeGitHub::fixture('event-issue_comment.deleted'), 'action' => 'edited'])->assertAccepted();

    expect($issue->refresh()->removed_at)->not->toBeNull()
        ->and($issue->chunks()->count())->toBe(0)
        ->and($comment->refresh()->removed_at)->not->toBeNull()
        ->and($comment->chunks()->count())->toBe(0);
});

it('moves an issue transferred between two synced repos, and removes one that left for a repo Donna does not sync', function (bool $synced) {
    githubConnected();
    fakeGitHub();
    $app = fibermadeApp();
    $site = Repository::factory()->named('fibermade-website')->create(['external_id' => '880002']);
    $issue = Issue::factory()->for($app)->create(['number' => 44, 'external_id' => '5500044']);
    Comment::factory()->on($issue)->create();
    $moved = [...collect(FakeGitHub::fixture('issues'))->firstWhere('number', 44), 'id' => 5599001, 'number' => 7, 'html_url' => 'https://github.com/joshevensen/fibermade-website/issues/7'];

    githubDelivers('issues', [
        ...FakeGitHub::fixture('event-issues.deleted'),
        'action' => 'transferred',
        'changes' => ['new_issue' => $moved, 'new_repository' => ['id' => $synced ? 880002 : 990099, 'name' => 'elsewhere']],
    ])->assertAccepted();

    $issue->refresh();

    if ($synced) {
        expect($issue)->repository_id->toBe($site->id)->number->toBe(7)->removed_at->toBeNull()
            ->and($issue->comments()->count())->toBe(1);
    } else {
        expect($issue)->repository_id->toBe($app->id)->removed_at->not->toBeNull();
    }
})->with(['to a synced repo' => true, 'to a repo Donna does not sync' => false]);

it('files a new comment under its issue', function () {
    githubConnected();
    fakeGitHub();
    fibermadeApp();

    githubDelivers('issue_comment', 'issue_comment.created')->assertAccepted();

    expect(Issue::query()->where('number', 42)->sole()->comments->sole())
        ->author->toBe('kristenyarn')
        ->body->toBe('Can studio three go the week after?');
});

// A push moves a pull request's head. CI is only what ran on the head it has now.
it('follows a pull request to its new head commit, where the old commit\'s failure no longer counts', function () {
    githubConnected();
    fakeGitHub();
    $app = fibermadeApp();
    $issue = Issue::factory()->for($app)->create(['number' => 44]);
    $pullRequest = PullRequest::factory()->for($app)->create(['number' => 51, 'head_sha' => 'aa11bb22cc33dd44ee55ff6677889900aabbccdd', 'external_updated_at' => '2026-11-28 16:00:00']);
    Check::factory()->for($pullRequest)->failed()->create();

    expect($pullRequest->ci())->toBe(CiResult::Failing);

    githubDelivers('pull_request', 'pull_request.synchronize')->assertAccepted();

    expect($pullRequest->refresh())
        ->head_sha->toBe('bb22cc33dd44ee55ff6677889900aabbccddee11')
        ->and($pullRequest->ci())->toBe(CiResult::None)
        // What it closes is asked of GitHub, not read out of its description.
        ->and($pullRequest->issues->modelKeys())->toBe([$issue->id]);
});

// A check run's payload has no updated_at, so it is only a signal: the run is fetched fresh.
it('fetches a check run fresh when one changes, and keeps it for the pull request it ran on', function () {
    githubConnected();
    $github = fakeGitHub();
    $pullRequest = PullRequest::factory()->for(fibermadeApp())->create(['number' => 48, 'head_sha' => '3f9c2a1b6d7e8f90123456789abcdef012345678']);

    githubDelivers('check_run', 'check_run.completed')->assertAccepted();

    expect($github->requested('*/check-runs/7001'))->toHaveCount(1)
        ->and($pullRequest->ci())->toBe(CiResult::Passing)
        ->and($pullRequest->checks()->sole())->name->toBe('API (Pint + tests)')->external_id->toBe('run:7001');
});

it('applies a milestone\'s new due date', function () {
    githubConnected();
    fakeGitHub();
    $milestone = Milestone::factory()->for(fibermadeApp())->create(['number' => 1, 'due_on' => '2027-01-25 08:00:00', 'external_updated_at' => '2026-11-26 16:00:00']);

    githubDelivers('milestone', 'milestone.edited')->assertAccepted();

    expect($milestone->refresh()->dueDate())->toBe('2027-02-01');
});

it('takes an archived repo out of the lists', function () {
    githubConnected();
    fakeGitHub();
    $app = fibermadeApp();

    githubDelivers('repository', 'repository.archived')->assertAccepted();

    expect($app->refresh()->isActive())->toBeFalse()
        ->and(Repository::query()->active()->count())->toBe(0);
});

// Story: "is GitHub syncing?" gets a true answer.
it('keeps the reason on the delivery and marks the integration failing when an event cannot be applied', function () {
    $integration = githubConnected();
    $delivery = WebhookDelivery::factory()->for($integration)->create(['event' => 'issues']);

    (new ApplyWebhook($delivery->id))->failed(new RuntimeException('GitHub answered 502'));

    expect($delivery->refresh()->error)->toBe('GitHub answered 502')
        ->and($integration->refresh())
        ->status->toBe(IntegrationStatus::Failing)
        ->last_error->toBe('Applying a GitHub issues event failed: GitHub answered 502');

    // Nothing in the delivery names a repo, so it is filed as a webhook failure of its own.
    expect($integration->settings['failures'])->toHaveKey('webhooks');
});

it('prunes deliveries after thirty days: they are a log, not memory', function () {
    $integration = githubConnected();
    $old = WebhookDelivery::factory()->for($integration)->create(['created_at' => now()->subDays(31)]);
    $recent = WebhookDelivery::factory()->for($integration)->create(['created_at' => now()->subDays(29)]);

    $this->artisan('model:prune', ['--model' => [WebhookDelivery::class]])->assertSuccessful();

    expect(WebhookDelivery::query()->pluck('id')->all())->toBe([$recent->id]);
});

// Uninstalling the App is how Josh disconnects an account: its repos leave the lists, and their rows stay.
it('takes an account\'s repos out of reach when the App is uninstalled from it or suspended', function (string $action) {
    $integration = githubConnected();
    fakeGitHub();
    $app = fibermadeApp();
    Issue::factory()->for($app)->create();
    $other = Repository::factory()->named('pattern-parser', 'ptrnformat')->create();

    githubDelivers('installation', [...FakeGitHub::fixture('event-installation.created'), 'action' => $action])->assertAccepted();

    expect($app->refresh()->removed_at)->not->toBeNull()
        ->and($other->refresh()->removed_at)->toBeNull()
        ->and($integration->refresh()->settings['installations']['1001']['status'])->toBe('removed')
        ->and(Issue::count())->toBe(1);
})->with(['deleted', 'suspend']);

it('takes a repo out of the lists when it is deleted or removed from the installation', function (string $event, array $payload) {
    githubConnected();
    fakeGitHub();
    $app = fibermadeApp();
    $site = Repository::factory()->named('fibermade-website')->create(['external_id' => '880002']);

    githubDelivers($event, $payload)->assertAccepted();

    expect($app->refresh()->removed_at)->not->toBeNull()
        ->and($site->refresh()->isActive())->toBeTrue();
})->with([
    'deleted on GitHub' => fn () => ['repository', [...FakeGitHub::fixture('event-repository.archived'), 'action' => 'deleted']],
    'removed from the installation' => fn () => ['installation_repositories', [
        'action' => 'removed',
        'installation' => ['id' => 1001],
        'repositories_added' => [],
        'repositories_removed' => [['id' => 880001, 'name' => 'fibermade-app', 'full_name' => 'joshevensen/fibermade-app']],
    ]],
]);

// A review's payload has no updated_at, so it is fetched fresh. A comment on a line of the diff keeps its place.
it('keeps a review\'s summary and a comment on a line of the diff under their pull request', function () {
    githubConnected();
    $github = fakeGitHub();
    fibermadeApp();
    $pull = collect(FakeGitHub::fixture('pulls'))->firstWhere('number', 51);
    $base = [...FakeGitHub::fixture('event-issues.closed'), 'pull_request' => $pull];
    unset($base['issue']);

    githubDelivers('pull_request_review', [...$base, 'action' => 'submitted', 'review' => ['id' => 9201, 'body' => 'An older wording.', 'state' => 'commented']])->assertAccepted();
    githubDelivers('pull_request_review_comment', [...$base, 'action' => 'created', 'comment' => FakeGitHub::fixture('review-comments')[0]])->assertAccepted();

    $comments = PullRequest::query()->where('number', 51)->sole()->comments;

    expect($github->requested('*/pulls/51/reviews/9201'))->toHaveCount(1)
        // What GitHub has now, not what the event carried.
        ->and($comments->firstWhere('kind', CommentKind::Review)->body)->toBe('Close. One thing on the minimum.')
        ->and($comments->firstWhere('kind', CommentKind::ReviewComment))
        ->path->toBe('resources/js/pages/OrderForm.tsx')
        ->line->toBe(88);
});

// CI from services that report commit statuses, and a suite finishing, both reach the pull request's CI.
it('counts a commit status toward the CI of the pull request whose head it is on', function () {
    githubConnected();
    fakeGitHub();
    $pullRequest = PullRequest::factory()->for(fibermadeApp())->create(['number' => 48, 'head_sha' => '3f9c2a1b6d7e8f90123456789abcdef012345678']);
    $status = [...FakeGitHub::fixture('statuses-48')[0], 'sha' => '3f9c2a1b6d7e8f90123456789abcdef012345678', 'state' => 'failure'];
    $event = [...FakeGitHub::fixture('event-issues.closed'), ...$status];
    unset($event['issue'], $event['action']);

    githubDelivers('status', $event)->assertAccepted();

    expect($pullRequest->ci())->toBe(CiResult::Failing)
        ->and($pullRequest->checks()->sole())->name->toBe('forge/preview')->conclusion->toBe('failure');
});

it('reads a commit\'s checks again when its suite finishes, in case one was missed', function () {
    githubConnected();
    fakeGitHub();
    $pullRequest = PullRequest::factory()->for(fibermadeApp())->create(['number' => 51, 'head_sha' => 'aa11bb22cc33dd44ee55ff6677889900aabbccdd']);
    $event = [...FakeGitHub::fixture('event-issues.closed'), 'action' => 'completed', 'check_suite' => ['id' => 4401, 'head_sha' => 'aa11bb22cc33dd44ee55ff6677889900aabbccdd', 'conclusion' => 'failure', 'pull_requests' => []]];
    unset($event['issue']);

    githubDelivers('check_suite', $event)->assertAccepted();

    expect($pullRequest->currentChecks()->pluck('name')->all())->toBe(['Build', 'Pint', 'Tests'])
        ->and($pullRequest->ci())->toBe(CiResult::Failing);
});

it('puts the issues of a deleted milestone back in no milestone', function () {
    githubConnected();
    fakeGitHub();
    $app = fibermadeApp();
    $milestone = Milestone::factory()->for($app)->create(['number' => 1]);
    $issue = Issue::factory()->for($app)->create(['milestone_id' => $milestone->id]);

    githubDelivers('milestone', [...FakeGitHub::fixture('event-milestone.edited'), 'action' => 'deleted'])->assertAccepted();

    expect($milestone->refresh()->removed_at)->not->toBeNull()
        ->and($issue->refresh()->milestone_id)->toBeNull();
});
