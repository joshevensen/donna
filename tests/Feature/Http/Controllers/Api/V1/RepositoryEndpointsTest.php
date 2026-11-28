<?php

use App\Ai\Agents\Donna;
use App\Models\Check;
use App\Models\Comment;
use App\Models\Cost;
use App\Models\Document;
use App\Models\Integration;
use App\Models\Issue;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\PullRequest;
use App\Models\Repository;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Embeddings;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

/*
 | /projects, /repos, /issue, /doc and the viewer answer from these. They
 | read Donna's own synced tables: no model call, no cost, and never GitHub.
 */

/**
 * Fibermade as two repos: the app has an issue in a milestone that a pull request closes.
 *
 * @return array{project: Project, app: Repository, site: Repository, launch: Milestone, issue: Issue, pullRequest: PullRequest}
 */
function fibermadeRepos(): array
{
    $project = Project::factory()->create(['name' => 'Fibermade', 'aliases' => ['FM']]);
    $app = Repository::factory()->named('fibermade-app')->create(['project_id' => $project->id, 'pushed_at' => '2026-11-28 16:00:00']);
    $site = Repository::factory()->named('fibermade-website')->create(['project_id' => $project->id, 'private' => false]);
    $launch = Milestone::factory()->for($app)->create(['title' => 'Launch', 'due_on' => '2027-01-25 08:00:00']);

    $issue = Issue::factory()->for($app)->create(['number' => 42, 'title' => 'Migrate a Shopify store', 'labels' => ['migration'], 'milestone_id' => $launch->id]);
    $pullRequest = PullRequest::factory()->for($app)->create(['number' => 48, 'title' => 'Shopify product import', 'head_sha' => '3f9c2a1b6d7e8f90123456789abcdef012345678']);
    $pullRequest->issues()->attach($issue);
    Check::factory()->for($pullRequest)->create(['name' => 'Tests', 'started_at' => '2026-11-28 16:00:00', 'completed_at' => '2026-11-28 16:02:00', 'url' => 'https://github.com/joshevensen/fibermade-app/actions/runs/1']);

    return compact('project', 'app', 'site', 'launch', 'issue', 'pullRequest');
}

it('returns 401 without a session', function (string $uri) {
    getJson($uri)->assertUnauthorized();
})->with([
    'repositories' => '/api/v1/repositories',
    'a repository' => '/api/v1/repositories/1',
    'an issue' => '/api/v1/issues/1',
    'a pull request' => '/api/v1/pull-requests/1',
    'a document' => '/api/v1/documents/1',
    'lookup' => '/api/v1/lookup?command=issue&repo=donna&number=1',
]);

// Story: /projects shows one line per project; Fibermade is two repos and its line covers both.
it('gives each project its line across all of its repos, and counts the repos in no project', function () {
    actingAs(User::factory()->create());
    ['project' => $project, 'app' => $app, 'site' => $site, 'pullRequest' => $passing] = fibermadeRepos();
    Issue::factory()->for($site)->create(['number' => 3]);
    Issue::factory()->for($app)->closed()->create();
    Issue::factory()->for($app)->removed()->create();
    $failing = PullRequest::factory()->for($site)->create(['number' => 5, 'title' => 'New hero', 'draft' => true]);
    Check::factory()->for($failing)->failed()->create();
    PullRequest::factory()->for($app)->merged()->create();
    Repository::factory()->named('dotfiles')->create();
    Repository::factory()->named('proposed-for')->create(['project_id' => Project::factory()->proposed()->create(['name' => 'Sandbox'])->id]);
    Repository::factory()->named('archived')->archived()->create();

    getJson('/api/v1/projects')
        ->assertOk()
        ->assertJsonPath('meta.unlinked_repositories', 2)
        // A proposal holds the repo it is for, but the repo isn't the project's until Josh agrees.
        ->assertJsonPath('data.1.name', 'Sandbox')
        ->assertJsonPath('data.1.repositories', [])
        ->assertJsonPath('data.0', [
            'id' => $project->id, 'name' => 'Fibermade', 'tier' => 'main', 'status' => 'active', 'owner' => null,
            'repositories' => [['id' => $app->id, 'name' => 'fibermade-app'], ['id' => $site->id, 'name' => 'fibermade-website']],
            'open_issues' => 2,
            'open_issues_with_pr' => 1,
            'pull_requests' => [
                ['id' => $passing->id, 'number' => 48, 'title' => 'Shopify product import', 'state' => 'open', 'draft' => false, 'ci' => 'passing', 'repository' => ['id' => $app->id, 'name' => 'fibermade-app']],
                ['id' => $failing->id, 'number' => 5, 'title' => 'New hero', 'state' => 'open', 'draft' => true, 'ci' => 'failing', 'repository' => ['id' => $site->id, 'name' => 'fibermade-website']],
            ],
        ]);
});

// Story: /repos lists my repos grouped by project. An archived one drops out.
it('lists repos by project then name, the ones in no tracked project last, and never an archived or removed one', function () {
    actingAs(User::factory()->create());
    fibermadeRepos();
    $proposed = Project::factory()->proposed()->create(['name' => 'Dotfiles']);
    Repository::factory()->named('dotfiles')->create(['project_id' => $proposed->id]);
    Repository::factory()->named('pattern-parser', 'ptrnformat')->create(['private' => false]);
    Repository::factory()->named('donna')->create(['project_id' => Project::factory()->parked()->create(['name' => 'Donna'])->id]);
    Repository::factory()->named('old-experiments')->archived()->create();
    Repository::factory()->named('deleted')->removed()->create();

    $response = getJson('/api/v1/repositories')->assertOk();

    expect($response->json('data.*.name'))->toBe(['donna', 'fibermade-app', 'fibermade-website', 'dotfiles', 'ptrnformat/pattern-parser'])
        ->and($response->json('data.*.project.status'))->toBe(['parked', 'active', 'active', 'proposed', null])
        ->and($response->json('data.1'))->toMatchArray([
            'name' => 'fibermade-app',
            'owner' => 'joshevensen',
            'private' => true,
            'url' => 'https://github.com/joshevensen/fibermade-app',
            'pushed_at' => '2026-11-28T16:00:00.000000Z',
        ]);
});

// Story: I tap a repo to browse its docs, open issues and open pull requests.
it('shows a repo with its docs by path, its open issues grouped by milestone soonest first, and its open pull requests', function () {
    actingAs(User::factory()->create());
    ['app' => $app, 'issue' => $issue, 'pullRequest' => $pullRequest, 'launch' => $launch] = fibermadeRepos();
    $undated = Milestone::factory()->for($app)->create(['title' => 'Someday']);
    $later = Milestone::factory()->for($app)->create(['title' => 'After launch', 'due_on' => '2027-03-01 08:00:00']);
    Issue::factory()->for($app)->create(['number' => 60, 'milestone_id' => $later->id]);
    Issue::factory()->for($app)->create(['number' => 61, 'milestone_id' => $undated->id]);
    Issue::factory()->for($app)->create(['number' => 39]);
    Issue::factory()->for($app)->create(['number' => 44, 'milestone_id' => $launch->id]);
    Issue::factory()->for($app)->closed()->create(['number' => 12]);
    Issue::factory()->for($app)->removed()->create(['number' => 13]);
    Document::factory()->for($app)->create(['path' => 'docs/launch.md']);
    Document::factory()->for($app)->create(['path' => 'README.md']);
    Document::factory()->for($app)->create(['path' => 'docs/brand-book.md', 'body' => null, 'skipped_reason' => 'too_large']);
    Document::factory()->for($app)->create(['path' => 'docs/gone.md', 'removed_at' => now()]);

    $response = getJson("/api/v1/repositories/{$app->id}")->assertOk();

    expect($response->json('data.documents.*.path'))->toBe(['README.md', 'docs/brand-book.md', 'docs/launch.md'])
        ->and($response->json('data.documents.1.skipped'))->toBeTrue()
        ->and($response->json('data.issue_groups.*.milestone.title'))->toBe(['Launch', 'After launch', 'Someday', null])
        ->and($response->json('data.issue_groups.0.milestone'))->toBe(['id' => $launch->id, 'title' => 'Launch', 'due_on' => '2027-01-25'])
        ->and($response->json('data.issue_groups.*.issues.*.number'))->toBe([42, 44, 60, 61, 39])
        ->and($response->json('data.issue_groups.0.issues.0'))->toBe([
            'id' => $issue->id, 'number' => 42, 'title' => 'Migrate a Shopify store', 'state' => 'open', 'labels' => ['migration'],
            'milestone' => ['id' => $launch->id, 'title' => 'Launch', 'due_on' => '2027-01-25'],
            'pull_requests' => [['id' => $pullRequest->id, 'number' => 48, 'state' => 'open', 'ci' => 'passing']],
        ])
        ->and($response->json('data.pull_requests'))->toBe([
            ['id' => $pullRequest->id, 'number' => 48, 'title' => 'Shopify product import', 'state' => 'open', 'draft' => false, 'ci' => 'passing'],
        ])
        ->and($response->json('data.project.name'))->toBe('Fibermade')
        ->and($response->json('data'))->not->toHaveKey('closed');
});

it('adds closed issues and pull requests a page at a time, most recently closed first', function () {
    actingAs(User::factory()->create());
    config(['donna.github.closed_per_page' => 2]);
    ['app' => $app] = fibermadeRepos();
    Issue::factory()->for($app)->closed()->create(['number' => 10, 'closed_at' => '2026-11-10 10:00:00']);
    Issue::factory()->for($app)->closed()->create(['number' => 11, 'closed_at' => '2026-11-12 10:00:00']);
    Issue::factory()->for($app)->closed()->create(['number' => 12, 'closed_at' => '2026-11-11 10:00:00']);
    PullRequest::factory()->for($app)->merged()->create(['number' => 20, 'closed_at' => '2026-11-12 10:00:00']);

    $first = getJson("/api/v1/repositories/{$app->id}?closed=1")->assertOk();
    $second = getJson("/api/v1/repositories/{$app->id}?closed=1&page=2")->assertOk();

    expect($first->json('data.closed.issues.*.number'))->toBe([11, 12])
        ->and($first->json('data.closed.pull_requests.*.state'))->toBe(['merged'])
        ->and($first->json('data.closed.next_page'))->toBe(2)
        ->and($second->json('data.closed.issues.*.number'))->toBe([10])
        ->and($second->json('data.closed.pull_requests'))->toBe([])
        ->and($second->json('data.closed.next_page'))->toBeNull();
});

// Story: /issue shows the issue as it is on GitHub: its body, its comments, the linked pull request and its CI.
it('shows an issue as written, with its comments in order and the pull request that closes it', function () {
    actingAs(User::factory()->create());
    ['issue' => $issue, 'app' => $app, 'pullRequest' => $pullRequest, 'launch' => $launch] = fibermadeRepos();
    $issue->update(['body' => "<!-- orc:issue -->\n\n## Goal\nBring products over.", 'assignees' => ['joshevensen'], 'opened_at' => '2026-11-20 15:00:00']);
    Comment::factory()->on($issue)->create(['author' => 'claude[bot]', 'body' => "<!-- orc:note -->\nOpened #48.", 'posted_at' => '2026-11-27 20:01:00']);
    $first = Comment::factory()->on($issue)->create(['author' => 'joshevensen', 'body' => 'Studio two goes first.', 'posted_at' => '2026-11-26 15:00:00', 'url' => 'https://github.com/joshevensen/fibermade-app/issues/42#issuecomment-9001']);
    Comment::factory()->on($issue)->create(['body' => 'Deleted on GitHub.', 'removed_at' => now()]);

    getJson("/api/v1/issues/{$issue->id}")
        ->assertOk()
        ->assertJson(['data' => [
            'id' => $issue->id, 'type' => 'issue', 'number' => 42, 'title' => 'Migrate a Shopify store',
            'body' => "<!-- orc:issue -->\n\n## Goal\nBring products over.",
            'state' => 'open', 'labels' => ['migration'], 'author' => 'joshevensen', 'assignees' => ['joshevensen'],
            'milestone' => ['id' => $launch->id, 'title' => 'Launch', 'due_on' => '2027-01-25'],
            'url' => 'https://github.com/joshevensen/fibermade-app/issues/42',
            'opened_at' => '2026-11-20T15:00:00.000000Z', 'closed_at' => null,
            'repository' => ['id' => $app->id, 'name' => 'fibermade-app'],
            'pull_requests' => [['id' => $pullRequest->id, 'number' => 48, 'title' => 'Shopify product import', 'state' => 'open', 'draft' => false, 'ci' => 'passing', 'repository' => ['id' => $app->id, 'name' => 'fibermade-app']]],
            'comments' => [
                ['id' => $first->id, 'kind' => 'conversation', 'author' => 'joshevensen', 'body' => 'Studio two goes first.', 'orc' => false, 'path' => null, 'line' => null, 'url' => 'https://github.com/joshevensen/fibermade-app/issues/42#issuecomment-9001', 'posted_at' => '2026-11-26T15:00:00.000000Z'],
                // Orc's own comments are marked, so the viewer can draw them quieter.
                ['author' => 'claude[bot]', 'orc' => true],
            ],
        ]])
        ->assertJsonCount(2, 'data.comments');
});

// Story: a pull request with its CI. A PR's checks are listed, from its latest commit only.
it('shows a pull request with the issue it closes and the checks on its latest commit', function () {
    actingAs(User::factory()->create());
    ['pullRequest' => $pullRequest, 'issue' => $issue, 'app' => $app] = fibermadeRepos();
    Check::factory()->for($pullRequest)->running()->create(['name' => 'Build', 'url' => null]);
    Check::factory()->for($pullRequest)->failed()->create(['name' => 'Pint', 'sha' => 'an-older-commit']);
    Comment::factory()->on($pullRequest)->create(['kind' => 'review_comment', 'path' => 'app/Jobs/Import.php', 'line' => 40]);

    getJson("/api/v1/pull-requests/{$pullRequest->id}")
        ->assertOk()
        ->assertJson(['data' => [
            'id' => $pullRequest->id, 'type' => 'pull_request', 'number' => 48, 'state' => 'open', 'draft' => false,
            'head_branch' => $pullRequest->head_branch, 'base_branch' => 'main', 'head_sha' => '3f9c2a1b6d7e8f90123456789abcdef012345678',
            'issues' => [['id' => $issue->id, 'number' => 42, 'title' => 'Migrate a Shopify store', 'state' => 'open', 'repository' => ['id' => $app->id, 'name' => 'fibermade-app']]],
            // One still running, none failed on this commit.
            'ci' => 'running',
            'checks' => [
                ['name' => 'Build', 'state' => 'running', 'url' => null, 'seconds' => null],
                ['name' => 'Tests', 'state' => 'passed', 'url' => 'https://github.com/joshevensen/fibermade-app/actions/runs/1', 'seconds' => 120],
            ],
            'comments' => [['kind' => 'review_comment', 'path' => 'app/Jobs/Import.php', 'line' => 40]],
        ]])
        ->assertJsonCount(2, 'data.checks');
});

// Story: /doc donna vision shows that doc.
it('shows a doc as written, and one too large to store as listed without text', function () {
    actingAs(User::factory()->create());
    $donna = Repository::factory()->named('donna')->create();
    $vision = Document::factory()->for($donna)->create(['path' => 'docs/vision.md', 'body' => "# Donna\n\nOne place.", 'size_bytes' => 19]);
    $huge = Document::factory()->for($donna)->create(['path' => 'docs/brand book.md', 'body' => null, 'size_bytes' => 734003, 'skipped_reason' => 'too_large']);

    getJson("/api/v1/documents/{$vision->id}")
        ->assertOk()
        ->assertJson(['data' => [
            'id' => $vision->id, 'path' => 'docs/vision.md', 'body' => "# Donna\n\nOne place.", 'skipped_reason' => null, 'truncated' => false, 'size_bytes' => 19,
            'url' => 'https://github.com/joshevensen/donna/blob/main/docs/vision.md',
            'repository' => ['id' => $donna->id, 'name' => 'donna'],
        ]]);

    getJson("/api/v1/documents/{$huge->id}")
        ->assertOk()
        ->assertJson(['data' => ['body' => null, 'skipped_reason' => 'too_large', 'url' => 'https://github.com/joshevensen/donna/blob/main/docs/brand%20book.md']]);
});

// Story: something deleted on GitHub is gone from what she knows; an archived repo drops out.
it('answers 404 for what is gone', function (string $uri) {
    actingAs(User::factory()->create());

    getJson($uri)->assertNotFound();
})->with([
    'an issue deleted on GitHub' => [fn (): string => '/api/v1/issues/'.Issue::factory()->removed()->create()->id],
    'a doc that left the repo' => [fn (): string => '/api/v1/documents/'.Document::factory()->create(['removed_at' => now()])->id],
    'an archived repo' => [fn (): string => '/api/v1/repositories/'.Repository::factory()->archived()->create()->id],
    'an issue in a repo Donna can no longer see' => [fn (): string => '/api/v1/issues/'.Issue::factory()->for(Repository::factory()->removed())->create()->id],
    'a pull request in an archived repo' => [fn (): string => '/api/v1/pull-requests/'.PullRequest::factory()->for(Repository::factory()->archived())->create()->id],
]);

// Story: /issue fibermade 42. The matching rules live in PHP, once.
it('matches /issue to an issue or a pull request', function (string $repo, int $number, array $titles, ?string $message) {
    actingAs(User::factory()->create());
    ['site' => $site, 'app' => $app] = fibermadeRepos();
    Issue::factory()->for($site)->create(['number' => 42, 'title' => 'Pricing page']);
    Issue::factory()->for($app)->removed()->create(['number' => 7]);
    $donna = Repository::factory()->named('donna')->create(['project_id' => Project::factory()->proposed()->create(['name' => 'Sandbox'])->id]);
    Issue::factory()->for($donna)->create(['number' => 17, 'title' => 'Voice notes']);

    $response = getJson('/api/v1/lookup?'.http_build_query(['command' => 'issue', 'repo' => $repo, 'number' => $number]))->assertOk();

    expect($response->json('data.matches.*.title'))->toBe($titles)
        ->and($response->json('data.message'))->toBe($message);
})->with([
    'by the repo\'s name' => ['fibermade-app', 42, ['#42 Migrate a Shopify store'], null],
    'a pull request, by its number' => ['Fibermade-App', 48, ['#48 Shopify product import'], null],
    'by a project\'s alias, in the one repo that has it' => ['fm', 48, ['#48 Shopify product import'], null],
    'by a project\'s name, in both of its repos' => ['fibermade', 42, ['#42 Migrate a Shopify store', '#42 Pricing page'], '#42 is in two repos. Which one?'],
    'a number that is not there' => ['donna', 99, [], "There's no #99 in donna. The latest is #17."],
    'an issue deleted on GitHub' => ['fibermade-app', 7, [], "There's no #7 in fibermade-app. The latest is #48."],
    'a repo nobody has heard of' => ['nope', 1, [], 'I don\'t have a repo or project called "nope". /repos lists them.'],
    'a project Josh has not agreed to' => ['Sandbox', 17, [], 'I don\'t have a repo or project called "Sandbox". /repos lists them.'],
]);

it('says which kind of thing each match is, and where', function () {
    actingAs(User::factory()->create());
    ['issue' => $issue, 'pullRequest' => $pullRequest] = fibermadeRepos();

    expect(getJson('/api/v1/lookup?command=issue&repo=fibermade-app&number=42')->json('data.matches'))
        ->toBe([['type' => 'issue', 'id' => $issue->id, 'title' => '#42 Migrate a Shopify store', 'repository' => 'fibermade-app']])
        ->and(getJson('/api/v1/lookup?command=issue&repo=fibermade-app&number=48')->json('data.matches.0'))
        ->toMatchArray(['type' => 'pull_request', 'id' => $pullRequest->id]);
});

// Story: /doc donna vision. A doc's path, then its file name, then anything that contains what was typed.
it('matches /doc to a doc', function (string $repo, string $query, array $paths, ?string $message) {
    actingAs(User::factory()->create());
    ['app' => $app, 'site' => $site] = fibermadeRepos();
    Document::factory()->for($app)->create(['path' => 'docs/launch.md']);
    Document::factory()->for($app)->create(['path' => 'docs/tech/launch-checklist.md']);
    Document::factory()->for($app)->create(['path' => 'README.md']);
    Document::factory()->for($site)->create(['path' => 'docs/launch.md']);
    Document::factory()->for($site)->create(['path' => 'docs/removed.md', 'removed_at' => now()]);

    $response = getJson('/api/v1/lookup?'.http_build_query(['command' => 'doc', 'repo' => $repo, 'q' => $query]))->assertOk();

    expect($response->json('data.matches.*.title'))->toBe($paths)
        ->and($response->json('data.matches.*.type'))->each->toBe('document')
        ->and($response->json('data.message'))->toBe($message);
})->with([
    'by its path' => ['fibermade-app', 'docs/tech/launch-checklist.md', ['docs/tech/launch-checklist.md'], null],
    'by its name, without the extension' => ['fibermade-app', 'launch', ['docs/launch.md'], null],
    'by its name, any case' => ['fibermade-app', 'readme', ['README.md'], null],
    'across a project\'s repos' => ['fibermade', 'launch', ['docs/launch.md', 'docs/launch.md'], 'Two docs match. Which one?'],
    'by part of its path, when nothing is named that' => ['fibermade-app', 'check', ['docs/tech/launch-checklist.md'], null],
    'several by part of a path' => ['fibermade-app', 'docs', ['docs/launch.md', 'docs/tech/launch-checklist.md'], 'Two docs match. Which one?'],
    'nothing like it' => ['fibermade-app', 'roadmap', [], 'There\'s no doc called "roadmap" in fibermade-app.'],
    'a doc that left the repo' => ['fibermade-website', 'removed', [], 'There\'s no doc called "removed" in fibermade-website.'],
    'a repo nobody has heard of' => ['nope', 'vision', [], 'I don\'t have a repo or project called "nope". /repos lists them.'],
]);

it('refuses a lookup that is missing its arguments', function (string $query, string $field) {
    actingAs(User::factory()->create());

    getJson("/api/v1/lookup?{$query}")->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'an issue without a number' => ['command=issue&repo=donna', 'number'],
    'a doc without a name' => ['command=doc&repo=donna', 'q'],
    'no repo' => ['command=issue&number=4', 'repo'],
    'another command' => ['command=merge&repo=donna', 'command'],
]);

// Story: reading without spending tokens. No model is called, nothing is spent, and GitHub is never asked.
it('answers without calling a model, recording a cost, or reaching GitHub', function (string $uri) {
    actingAs(User::factory()->create());
    Integration::factory()->installed()->withCredentials()->create();
    ['app' => $app, 'issue' => $issue, 'pullRequest' => $pullRequest] = fibermadeRepos();
    $document = Document::factory()->for($app)->create(['path' => 'docs/vision.md']);

    Donna::fake()->preventStrayPrompts();
    Embeddings::fake()->preventStrayEmbeddings();
    Http::fake();

    getJson(strtr($uri, ['{repository}' => $app->id, '{issue}' => $issue->id, '{pullRequest}' => $pullRequest->id, '{document}' => $document->id]))->assertOk();

    Donna::assertNeverPrompted();
    Embeddings::assertNothingGenerated();
    Http::assertNothingSent();
    expect(Cost::count())->toBe(0);
})->with([
    'projects' => '/api/v1/projects',
    'repositories' => '/api/v1/repositories',
    'a repository' => '/api/v1/repositories/{repository}?closed=1',
    'an issue' => '/api/v1/issues/{issue}',
    'a pull request' => '/api/v1/pull-requests/{pullRequest}',
    'a document' => '/api/v1/documents/{document}',
    '/issue' => '/api/v1/lookup?command=issue&repo=fibermade&number=42',
    '/doc' => '/api/v1/lookup?command=doc&repo=fibermade&q=vision',
]);
