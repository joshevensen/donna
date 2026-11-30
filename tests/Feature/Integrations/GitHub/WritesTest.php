<?php

use App\Enums\ActionStatus;
use App\Integrations\GitHub\Jobs\CatchUp;
use App\Models\Action;
use App\Models\Comment;
use App\Models\Issue;
use Illuminate\Support\Facades\Queue;
use Tests\Fakes\FakeGitHub;

use function Pest\Laravel\artisan;

beforeEach(function () {
    donnaExists();
    fakeEmbeddings();
});

// Story: what she writes appears in her own copy straight away. It doesn't wait for GitHub's webhook.
it('has the comment she posted in her own copy at once, and a late older webhook doesn\'t undo it', function () {
    ['issue' => $issue] = githubWritable();
    fakeGitHub()->acceptsWrites();
    donnaCalls([['github_comment', ['repository' => 'fibermade-app', 'number' => 42, 'body' => 'Studio two goes first.']]]);

    joshTaps(Action::query()->sole())->assertOk()->assertJsonPath('data.status', 'executed');

    $comment = Comment::query()->sole();

    expect($comment)->body->toBe('Studio two goes first.')->author->toBe('donna-for-josh[bot]')
        ->and($comment->commentable->is($issue))->toBeTrue();

    // GitHub's own webhook for it arrives late, carrying an older copy.
    $event = FakeGitHub::fixture('event-issue_comment.created');
    $event['comment'] = [...$event['comment'], 'id' => (int) $comment->external_id, 'body' => 'An older copy.', 'updated_at' => now()->subHour()->toIso8601ZuluString()];
    githubDelivers('issue_comment', $event)->assertAccepted();

    expect(Comment::query()->sole()->body)->toBe('Studio two goes first.');
});

// A filed issue is written in Orc's `idea` format, so `/orc:ship {number}` can pick it up.
it('files an issue as an Orc idea on Josh\'s tap, and has it in her copy', function () {
    ['repository' => $repository] = githubWritable();
    $github = fakeGitHub()->acceptsWrites();

    donnaCalls([['github_create_issue', [
        'repository' => 'fibermade-app',
        'title' => 'Import times out past 150 products',
        'goal' => 'The Shopify import should cope with stores of more than 150 products.',
        'open_questions' => ['Is 90 seconds the limit, or the queue timeout?'],
    ]]], said: 'Write that up as an issue.');

    $action = Action::query()->sole();
    expect($action->summary)->toBe('New issue in fibermade-app: Import times out past 150 products');

    joshTaps($action)->assertOk()->assertJsonPath('data.status', 'executed')->assertJsonPath('data.url', 'https://github.com/joshevensen/fibermade-app/issues/77');

    [[$method, $path, $sent]] = $github->written();

    expect([$method, $path])->toBe(['POST', '/repos/joshevensen/fibermade-app/issues'])
        ->and($sent['title'])->toBe('Import times out past 150 products')
        ->and($sent['body'])->toBe("<!-- orc:idea -->\n## Goal\nThe Shopify import should cope with stores of more than 150 products.\n\n## Why\nNot stated.\n\n## Open questions\n- Is 90 seconds the limit, or the queue timeout?\n")
        ->and(Issue::query()->where('repository_id', $repository->id)->where('number', 77)->sole()->title)->toBe('Import times out past 150 products');
});

// GitHub answers a label change with the label list, which has no `updated_at`: the issue is fetched again.
it('changes labels on Josh\'s tap, then fetches the issue again so her copy has them', function () {
    ['issue' => $issue] = githubWritable();
    $issue->update(['labels' => ['migration', 'needs-info']]);
    $github = fakeGitHub()->acceptsWrites(['ready', 'needs-info']);
    orcDefinesLabels(['ready' => 'Ready to ship', 'needs-info' => 'Waiting on an answer']);

    donnaCalls([['github_label', ['repository' => 'fibermade-app', 'number' => 42, 'add' => ['ready'], 'remove' => ['needs-info']]]], said: 'Mark #42 ready.');

    $action = Action::query()->sole();
    expect($action)->summary->toBe('Change labels on fibermade-app #42')->status->toBe(ActionStatus::Pending);

    joshTaps($action)->assertOk()->assertJsonPath('data.status', 'executed');

    expect($github->written())->toBe([
        ['POST', '/repos/joshevensen/fibermade-app/issues/42/labels', ['labels' => ['ready']]],
        ['DELETE', '/repos/joshevensen/fibermade-app/issues/42/labels/needs-info', []],
    ])
        ->and(last($github->requested('/repos/joshevensen/fibermade-app/issues/42')))->toBe('/repos/joshevensen/fibermade-app/issues/42')
        ->and($issue->refresh()->labels)->toBe(['migration', 'ready']);
});

it('says only what really changed when a label to remove wasn\'t on the issue, and that it is unclear when a change went through in part', function () {
    githubWritable();
    $github = fakeGitHub()->acceptsWrites(['ready', 'needs-info', 'blocked']);
    orcDefinesLabels(['ready' => 'Ready to ship', 'needs-info' => 'Waiting on an answer', 'blocked' => 'Stuck']);

    // "needs-info" isn't on #42: GitHub answers that removal with a 404, and nothing was removed.
    donnaCalls([['github_label', ['repository' => 'fibermade-app', 'number' => 42, 'add' => ['ready'], 'remove' => ['needs-info']]]]);
    joshTaps(Action::query()->sole())->assertOk()->assertJsonPath('data.status', 'executed');

    expect(Action::query()->sole()->result)->toMatchArray(['added' => ['ready'], 'removed' => []]);

    // The add goes through, then the removal is refused: part of it is on GitHub.
    $github->respond('/repos/joshevensen/fibermade-app/issues/42/labels/ready', ['message' => 'Server Error'], 500);
    donnaCalls([['github_label', ['repository' => 'fibermade-app', 'number' => 42, 'add' => ['blocked'], 'remove' => ['ready']]]]);

    joshTaps(Action::query()->latest('id')->first())->assertOk()
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.unknown', true)
        ->assertJsonPath('data.error', fn (string $error): bool => str_starts_with($error, 'Only part of it went through (added blocked)'));
});

it('answers in words, and proposes nothing, when GitHub can\'t be asked whether a label exists', function () {
    githubWritable();
    fakeGitHub()->acceptsWrites()->respond('/repos/joshevensen/fibermade-app/labels/ready', ['message' => 'Server Error'], 500);
    orcDefinesLabels(['ready' => 'Ready to ship']);

    [$told] = donnaCalls([['github_label', ['repository' => 'fibermade-app', 'number' => 42, 'add' => ['ready']]]]);

    expect($told)->toContain('Nothing was proposed')->toContain('couldn\'t reach GitHub to check the label')
        ->and(Action::count())->toBe(0);
});

// Labels: refused with a plain reason before anything is proposed.
it('proposes no label change for a label outside Orc\'s set, one the repo doesn\'t have, or when Orc has published none', function (array $orcs, array $inRepo, string $reason) {
    githubWritable();
    $github = fakeGitHub()->acceptsWrites($inRepo);

    if ($orcs !== []) {
        orcDefinesLabels($orcs);
    }

    [$told] = donnaCalls([['github_label', ['repository' => 'fibermade-app', 'number' => 42, 'add' => ['ready']]]]);

    expect($told)->toContain('Nothing was proposed')->toContain($reason)
        ->and(Action::count())->toBe(0)
        ->and($github->written())->toBe([]);
})->with([
    'Orc has published no set' => [[], ['ready'], 'Orc hasn\'t defined any labels yet'],
    'outside Orc\'s set' => [['blocked' => 'Stuck'], ['ready'], '"ready" isn\'t in the set of labels Orc defines (blocked)'],
    'missing from the repo' => [['ready' => 'Ready to ship'], [], 'The label "ready" doesn\'t exist in fibermade-app'],
]);

it('never creates a label: one deleted from the repo after it was proposed fails on the tap, and nothing is sent', function () {
    githubWritable();
    $github = fakeGitHub()->acceptsWrites(['ready']);
    orcDefinesLabels(['ready' => 'Ready to ship']);
    donnaCalls([['github_label', ['repository' => 'fibermade-app', 'number' => 42, 'add' => ['ready']]]]);

    $github->respond('/repos/joshevensen/fibermade-app/labels/ready', ['message' => 'Not Found'], 404);

    joshTaps(Action::query()->sole())->assertOk()->assertJsonPath('data.status', 'failed')->assertJsonPath('data.error', fn (string $error): bool => str_contains($error, 'doesn\'t exist in fibermade-app any more'));

    expect($github->written())->toBe([]);
});

// Limits: a comment or issue body can be at most 65,536 characters. Titles are cut to GitHub's limit.
it('refuses text over GitHub\'s limit before proposing it, and cuts a title to fit', function () {
    githubWritable();
    fakeGitHub();

    [$tooLong] = donnaCalls([['github_comment', ['repository' => 'fibermade-app', 'number' => 42, 'body' => str_repeat('a', 65537)]]]);
    donnaCalls([['github_create_issue', ['repository' => 'fibermade-app', 'title' => str_repeat('Long title ', 40), 'goal' => 'Shorter titles.']]]);

    expect($tooLong)->toContain('at most 65,536 characters')
        ->and(mb_strlen(Action::query()->sole()->payload['title']))->toBeLessThanOrEqual(256);
});

// The installation permissions are written by `donna:github` and the hourly catch-up, so a missing write permission is known.
it('learns from the catch-up whether each installation may write, and says so in the status', function (string $issues, string $status) {
    Queue::fake();
    githubConnected();
    $installation = FakeGitHub::fixture('installations')[0];
    $installation['permissions']['issues'] = $issues;
    fakeGitHub()->respond('/app/installations', [$installation]);

    app()->call([new CatchUp, 'handle']);

    artisan('donna:github --status')->expectsOutputToContain($status)->assertSuccessful();
})->with([
    'accepted' => ['write', 'can write (issues, comments, labels)'],
    'not accepted yet' => ['read', 'read-only: the new permissions haven\'t been accepted there yet'],
]);
