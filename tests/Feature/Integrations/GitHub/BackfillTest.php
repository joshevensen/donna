<?php

use App\Enums\CiResult;
use App\Enums\CommentKind;
use App\Enums\IntegrationStatus;
use App\Enums\PullRequestState;
use App\Integrations\GitHub\GitHub;
use App\Integrations\GitHub\Jobs\CatchUp;
use App\Integrations\GitHub\Jobs\SweepDeletions;
use App\Integrations\GitHub\Jobs\SyncInstallation;
use App\Integrations\GitHub\Jobs\SyncRepository;
use App\Integrations\GitHub\RateLimited;
use App\Integrations\GitHub\RepositorySync;
use App\Models\Comment;
use App\Models\Document;
use App\Models\Integration;
use App\Models\Issue;
use App\Models\Milestone;
use App\Models\Repository;
use App\Models\SourceChunk;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Fakes\FakeGitHub;

use function Pest\Laravel\travelTo;

beforeEach(function () {
    fakeEmbeddings();
});

// Story: every repo on Josh's account that isn't archived, with its issues, pull requests, comments, CI and docs.
it('fills repos, milestones, issues, pull requests, comments, checks, links and docs from GitHub', function () {
    $integration = githubConnected();
    fakeGitHub();

    SyncInstallation::dispatchSync(1001, full: true);

    $app = Repository::query()->where('name', 'fibermade-app')->sole();

    // Forks are someone else's code; an archived repo is known but not listed.
    expect(Repository::query()->active()->pluck('name')->sort()->values()->all())->toBe(['fibermade-app', 'fibermade-website'])
        ->and(Repository::query()->where('name', 'laravel-ai')->exists())->toBeFalse()
        ->and(Repository::query()->where('name', 'old-experiments')->sole()->archived_at)->not->toBeNull()
        ->and($app->synced_at)->not->toBeNull();

    // GitHub lists pull requests among the issues: #48 is not an issue.
    expect($app->issues()->pluck('number')->sort()->values()->all())->toBe([39, 42, 44]);

    $issue = $app->issues()->where('number', 42)->sole();

    expect($issue)
        ->title->toBe("Migrate a Shopify store's products and stock")
        ->assignees->toBe(['joshevensen'])
        ->labels->toBe(['migration'])
        ->author->toBe('joshevensen')
        ->and($issue->milestone)
        ->title->toBe('Launch')
        ->and($issue->milestone->dueDate())->toBe('2027-01-25')
        ->and($issue->pullRequests->pluck('number')->all())->toBe([48])
        ->and($issue->comments->pluck('author')->all())->toBe(['joshevensen', 'claude[bot]']);

    $failing = $app->pullRequests()->where('number', 51)->sole();
    $passing = $app->pullRequests()->where('number', 48)->sole();

    expect($app->pullRequests()->where('number', 50)->sole()->state)->toBe(PullRequestState::Merged)
        ->and($passing->ci())->toBe(CiResult::Passing)
        // A check run and a commit status, both on its head commit.
        ->and($passing->currentChecks()->pluck('name')->all())->toBe(['API (Pint + tests)', 'forge/preview'])
        ->and($failing->ci())->toBe(CiResult::Failing)
        ->and($failing->issues->pluck('number')->all())->toBe([44]);

    // A comment on a line of the diff keeps its place; a review with words is kept, a bare approval isn't.
    expect($failing->comments()->where('kind', CommentKind::ReviewComment)->sole())
        ->path->toBe('resources/js/pages/OrderForm.tsx')
        ->line->toBe(88)
        ->and($failing->comments()->where('kind', CommentKind::Review)->pluck('body')->all())->toBe(['Close. One thing on the minimum.']);

    // READMEs, docs and Orc's rules; never vendored files or code. A doc too large to store is listed with the reason.
    expect($app->documents()->byPath()->pluck('skipped_reason', 'path')->all())->toBe([
        '.orc/decisions/resolved.md' => null,
        'README.md' => null,
        'docs/brand-book.md' => 'too_large',
        'docs/launch.md' => null,
    ])
        ->and($app->documents()->where('path', 'docs/launch.md')->sole()->body)->toContain('Dyers open on January 25.')
        ->and($app->documents()->where('path', 'docs/brand-book.md')->sole()->body)->toBeNull();

    expect($integration->refresh())
        ->status->toBe(IntegrationStatus::Connected)
        ->last_synced_at->not->toBeNull();
});

// Story: what she knows is current without Josh asking. The catch-up is the net under the webhooks.
it('asks only for what changed since the last sync, and applies a change a webhook missed', function () {
    githubConnected();
    $github = fakeGitHub();
    travelTo('2026-11-28 18:00:00');
    SyncInstallation::dispatchSync(1001, full: true);

    // #44 was closed on GitHub and the webhook never arrived.
    $closed = [...collect(FakeGitHub::fixture('issues'))->firstWhere('number', 44), 'state' => 'closed', 'closed_at' => '2026-11-28T18:30:00Z', 'updated_at' => '2026-11-28T18:30:00Z'];
    $github->respond('/repos/joshevensen/fibermade-app/issues', [$closed]);
    travelTo('2026-11-28 19:00:00');

    SyncInstallation::dispatchSync(1001);

    $asked = collect($github->requests())->last(fn (Request $request): bool => str_contains($request->url(), '/fibermade-app/issues?'));

    // Ten minutes of overlap, so nothing falls between two runs.
    expect($asked['since'])->toBe('2026-11-28T17:50:00Z')
        ->and(Issue::query()->where('number', 44)->sole()->isOpen())->toBeFalse()
        ->and(Issue::query()->where('number', 42)->sole()->isOpen())->toBeTrue();
});

it('marks a repo that was archived or is no longer listed, and brings it back when it returns', function () {
    githubConnected();
    $github = fakeGitHub();
    SyncInstallation::dispatchSync(1001, full: true);

    $listing = FakeGitHub::fixture('installation-repositories');
    [$app, $site] = $listing['repositories'];

    // The website was archived; the app was taken out of the installation.
    $github->respond('/installation/repositories', ['total_count' => 1, 'repositories' => [[...$site, 'archived' => true]]]);
    SyncInstallation::dispatchSync(1001);

    expect(Repository::query()->active()->count())->toBe(0)
        ->and(Repository::query()->where('name', 'fibermade-website')->sole()->archived_at)->not->toBeNull()
        ->and(Repository::query()->where('name', 'fibermade-app')->sole()->removed_at)->not->toBeNull()
        // Its rows stay.
        ->and(Issue::query()->count())->toBe(3);

    $github->respond('/installation/repositories', ['total_count' => 2, 'repositories' => [$app, $site]]);
    SyncInstallation::dispatchSync(1001);

    expect(Repository::query()->active()->pluck('name')->sort()->values()->all())->toBe(['fibermade-app', 'fibermade-website']);
});

// Story: something deleted on GitHub is gone from what she knows. A deletion isn't an update, so the weekly pass finds it.
it('marks an issue and a comment GitHub no longer has, found by the weekly sweep, and drops them from search', function () {
    githubConnected();
    $github = fakeGitHub();
    SyncInstallation::dispatchSync(1001, full: true);
    $issue = Issue::query()->where('number', 44)->sole();
    $comment = Comment::query()->where('external_id', '9001')->sole();

    expect($issue->chunks()->count())->toBeGreaterThan(0)->and($comment->chunks()->count())->toBeGreaterThan(0);

    // GitHub now lists everything but #44 and comment 9001.
    $github->respond('/repos/joshevensen/fibermade-app/issues', collect(FakeGitHub::fixture('issues'))->reject(fn (array $issue): bool => $issue['number'] === 44)->values()->all());
    $github->respond('/repos/joshevensen/fibermade-app/issues/comments', collect(FakeGitHub::fixture('issue-comments'))->reject(fn (array $comment): bool => $comment['id'] === 9001)->values()->all());

    SweepDeletions::dispatchSync();

    expect($issue->refresh()->removed_at)->not->toBeNull()
        ->and($comment->refresh()->removed_at)->not->toBeNull()
        ->and($issue->chunks()->count())->toBe(0)
        ->and($comment->chunks()->count())->toBe(0)
        ->and(Issue::query()->present()->pluck('number')->sort()->values()->all())->toBe([39, 42])
        ->and(Issue::query()->where('number', 42)->sole()->comments->pluck('external_id')->all())->toBe(['9002']);
});

// A push to the default branch re-reads the tree and fetches only the files whose blob changed.
it('updates only the docs whose blob changed, and marks one that left the repo', function () {
    githubConnected();
    $github = fakeGitHub();
    SyncInstallation::dispatchSync(1001, full: true);
    $app = Repository::query()->where('name', 'fibermade-app')->sole();
    $before = count($github->requested('*/git/blobs/*'));

    $tree = FakeGitHub::fixture('tree');
    $tree['tree'] = collect($tree['tree'])
        ->reject(fn (array $file): bool => $file['path'] === 'README.md')
        ->map(fn (array $file): array => $file['path'] === 'docs/launch.md' ? [...$file, 'sha' => 'b10b0000000000000000000000000000000000ff'] : $file)
        ->values()->all();
    $github->respond('/repos/joshevensen/fibermade-app/git/trees/main', $tree);
    $github->respond('/repos/joshevensen/fibermade-app/git/blobs/b10b0000000000000000000000000000000000ff', ['content' => base64_encode("# Launch plan\n\nDyers open on February 1.\n"), 'encoding' => 'base64']);

    githubDelivers('push', 'push')->assertAccepted();

    expect(array_slice($github->requested('*/git/blobs/*'), $before))->toBe(['/repos/joshevensen/fibermade-app/git/blobs/b10b0000000000000000000000000000000000ff'])
        ->and($app->documents()->where('path', 'docs/launch.md')->sole()->body)->toContain('February 1')
        ->and($app->documents()->where('path', 'README.md')->sole()->removed_at)->not->toBeNull()
        ->and(Document::query()->present()->where('repository_id', $app->id)->count())->toBe(3)
        // What she can find follows: the old text and the removed file are gone from search.
        ->and(SourceChunk::query()->where('body', 'like', '%January 25%')->where('chunkable_type', 'document')->exists())->toBeFalse()
        ->and(SourceChunk::query()->where('heading_path', 'like', 'README.md%')->exists())->toBeFalse();
});

it('stops before GitHub\'s hourly allowance runs out and picks up after the reset', function () {
    githubConnected();
    travelTo('2026-11-28 18:00:00');
    $reset = now()->addMinutes(20)->getTimestamp();
    fakeGitHub()->respond('/repos/joshevensen/fibermade-app/milestones', [], headers: ['X-RateLimit-Remaining' => '90', 'X-RateLimit-Reset' => (string) $reset]);
    $repository = Repository::factory()->named('fibermade-app')->create(['synced_at' => null]);

    $job = (new SyncRepository($repository->id))->withFakeQueueInteractions();
    $job->handle(app(RepositorySync::class));

    // Twenty minutes to the reset, and a little slack.
    $job->assertReleased(delay: 20 * 60 + 15);
    expect($repository->refresh()->synced_at)->toBeNull()
        ->and(fn () => app(RepositorySync::class)->sync($repository))->toThrow(RateLimited::class);
});

// Story: "is GitHub syncing?" gets a true answer, and never a stack trace. One repo syncing fine can't hide another that isn't.
it('marks the integration failing when a sync gives up, until that same thing syncs cleanly', function () {
    $integration = githubConnected();
    fakeGitHub();
    $app = Repository::factory()->named('fibermade-app')->create(['external_id' => '880001']);
    $site = Repository::factory()->named('fibermade-website')->create(['external_id' => '880002']);

    (new SyncRepository($app->id))->failed(new RuntimeException('cURL error 28: Operation timed out'));

    expect($integration->refresh())
        ->status->toBe(IntegrationStatus::Failing)
        ->last_error->toBe('Syncing joshevensen/fibermade-app failed: cURL error 28: Operation timed out')
        ->last_error_at->not->toBeNull();

    // Another repo syncing cleanly says nothing about this one.
    SyncRepository::dispatchSync($site->id);

    expect($integration->refresh()->status)->toBe(IntegrationStatus::Failing);

    SyncRepository::dispatchSync($app->id);

    expect($integration->refresh())
        ->status->toBe(IntegrationStatus::Connected)
        ->last_error->toBeNull()
        ->last_synced_at->not->toBeNull();
});

// A repo with more issues than fit on one page of GitHub's API is read to the end, each page once.
it('follows GitHub\'s pages to the end, keeping the query the next link carries', function () {
    githubConnected();
    $github = fakeGitHub();
    $issues = collect(FakeGitHub::fixture('issues'))->reject(fn (array $issue): bool => isset($issue['pull_request']))->values();
    $next = 'https://api.github.com/repos/joshevensen/fibermade-app/issues?state=all&sort=updated&direction=desc&per_page=100&page=2';

    $github->respond('/repos/joshevensen/fibermade-app/issues', fn (Request $request) => ($request['page'] ?? null) === '2'
        ? Http::response([$issues[2]], 200, ['X-RateLimit-Remaining' => '4900'])
        : Http::response([$issues[0], $issues[1]], 200, ['X-RateLimit-Remaining' => '4900', 'Link' => "<{$next}>; rel=\"next\", <{$next}>; rel=\"last\""]));

    SyncRepository::dispatchSync(Repository::factory()->named('fibermade-app')->create()->id);

    $asked = collect($github->requests())->filter(fn (Request $request): bool => str_contains($request->url(), '/fibermade-app/issues?'))->values();

    expect(Issue::query()->pluck('number')->sort()->values()->all())->toBe([39, 42, 44])
        ->and($asked)->toHaveCount(2)
        ->and($asked[1]->url())->toBe($next);
});

// A milestone deleted on GitHub while its webhook was missed: the next sync notices, because milestones are always listed whole.
it('removes a milestone GitHub no longer lists, and its issues go back to no milestone', function () {
    githubConnected();
    fakeGitHub();
    $app = Repository::factory()->named('fibermade-app')->create();
    $gone = Milestone::factory()->for($app)->create(['number' => 9, 'title' => 'Abandoned']);
    $issue = Issue::factory()->for($app)->create(['number' => 77, 'milestone_id' => $gone->id]);

    SyncRepository::dispatchSync($app->id);

    expect($gone->refresh()->removed_at)->not->toBeNull()
        ->and($issue->refresh()->milestone_id)->toBeNull()
        ->and($app->milestones()->whereNull('removed_at')->pluck('title')->all())->toBe(['Launch']);
});

// An installation whose "deleted" webhook never arrived is still found gone, and a suspended one can't be read.
it('stops syncing an installation GitHub no longer lists or has suspended, and takes its repos out of reach', function (array $listed) {
    Queue::fake();
    $integration = githubConnected();
    fakeGitHub()->respond('/app/installations', $listed);
    $repository = Repository::factory()->named('fibermade-app')->create();

    (new CatchUp)->handle(app(GitHub::class));

    expect($integration->refresh()->settings['installations']['1001']['status'])->toBe('removed')
        ->and($repository->refresh()->removed_at)->not->toBeNull();
    Queue::assertNotPushed(SyncInstallation::class);
})->with([
    'no longer listed' => [[]],
    'suspended' => [[[...FakeGitHub::fixture('installations')[0], 'suspended_at' => '2026-11-28T12:00:00Z']]],
]);

it('never syncs an installation Donna does not accept', function () {
    Integration::factory()->withCredentials()->create(['settings' => ['installations' => ['2002' => ['account' => 'somebody-else', 'status' => 'ignored']]]]);
    $github = fakeGitHub();

    SyncInstallation::dispatchSync(2002, full: true);

    expect($github->requests())->toBe([])->and(Repository::count())->toBe(0);
});
