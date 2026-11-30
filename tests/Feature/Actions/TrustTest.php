<?php

use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Enums\TrustGrantState;
use App\Jobs\EmbedMessage;
use App\Jobs\TagTopics;
use App\Models\Action;
use App\Models\Fact;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Repository;
use App\Models\TrustGrant;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\travel;

/**
 * Comments Josh approved with a tap exactly as proposed, in one repo.
 */
function approvedComments(Repository $repository, int $count): void
{
    Action::factory()->approved()->count($count)->for($repository)->create();
}

function comment(string $body = 'Studio two goes first.', string $repository = 'fibermade-app'): array
{
    return ['github_comment', ['repository' => $repository, 'number' => 42, 'body' => $body]];
}

beforeEach(function () {
    donnaExists();
    fakeEmbeddings();
    Queue::fake([EmbedMessage::class, TagTopics::class]);
});

// Story: after I have approved ten of one kind unchanged, in the same repo, she offers to stop asking. The offer is made once.
it('has her offer to stop asking after ten approvals as written in one repo, and only once', function () {
    ['repository' => $repository] = githubWritable();
    approvedComments($repository, 9);

    expect(answerTo('Morning.')[1]->prompt)->not->toContain('Offer, in a line');

    approvedComments($repository, 1);

    expect(answerTo('Morning.')[1]->prompt)->toContain('He has approved your last 10 comments in fibermade-app exactly as you wrote them')
        ->and(TrustGrant::query()->sole())->state->toBe(TrustGrantState::Offered)->action_type->toBe(ActionType::GitHubComment)
        ->and(answerTo('And again.')[1]->prompt)->not->toContain('Offer, in a line');

    // Not repeated until another ten after that.
    travel(1)->minutes();
    approvedComments($repository, 10);

    expect(answerTo('Morning.')[1]->prompt)->toContain('Offer, in a line');
});

// A decline, or a draft I had her change, starts the count again.
it('starts the count again after a decline or a changed draft', function (Closure $interruption) {
    ['repository' => $repository] = githubWritable();
    approvedComments($repository, 6);
    $interruption($repository);
    approvedComments($repository, 9);

    expect(answerTo('Morning.')[1]->prompt)->not->toContain('Offer, in a line');

    approvedComments($repository, 1);

    expect(answerTo('Morning.')[1]->prompt)->toContain('Offer, in a line');
})->with([
    'a decline' => [fn (Repository $repository) => Action::factory()->declined()->for($repository)->create()],
    'a changed draft, approved' => [function (Repository $repository) {
        $first = Action::factory()->for($repository)->create(['status' => ActionStatus::Superseded]);
        Action::factory()->approved()->for($repository)->create(['supersedes_id' => $first->id]);
    }],
]);

// Loosening needs a tap: saying yes in the chat is not enough.
it('grants trust only on Josh\'s tap, then posts at once in that repo with a line in her reply, and nowhere else', function () {
    ['repository' => $repository] = githubWritable();
    $other = Repository::factory()->named('donna')->has(Issue::factory()->state(['number' => 42]))->create();
    $github = fakeGitHub()->acceptsWrites();

    [$told] = donnaCalls([['grant_trust', ['repository' => 'fibermade-app', 'kind' => 'comment']]], said: 'Yes, just handle comments there.');
    $card = Action::query()->sole();

    expect($card)->type->toBe(ActionType::TrustGrant)->status->toBe(ActionStatus::Pending)
        ->and($told)->toContain('Waiting for Josh\'s approval')
        ->and(TrustGrant::query()->granted()->count())->toBe(0);

    // His yes in the chat granted nothing: a comment still waits.
    donnaCalls([comment('Before the tap.')]);
    expect(Action::query()->latest('id')->first()->status)->toBe(ActionStatus::Pending)
        ->and($github->written())->toBe([]);

    joshTaps($card)->assertOk()->assertJsonPath('data.status', 'executed');

    donnaCalls([comment()]);
    $posted = Action::query()->latest('id')->first();

    expect($posted)->status->toBe(ActionStatus::Executed)->autonomous->toBeTrue()->trust_grant_id->toBe(TrustGrant::query()->granted()->sole()->id)
        ->and($github->written())->toBe([['POST', '/repos/joshevensen/fibermade-app/issues/42/comments', ['body' => 'Studio two goes first.']]])
        ->and(donnasReply()->body)->toBe("Done.\n\nCommented on fibermade-app #42. [View on GitHub](https://github.com/joshevensen/fibermade-app/issues/42#issuecomment-99)");

    // Another repo earns its own: nothing carries over.
    donnaCalls([comment(repository: 'donna')]);

    expect(Action::query()->latest('id')->first())->status->toBe(ActionStatus::Pending)->repository_id->toBe($other->id)
        ->and($github->written())->toHaveCount(1);
});

// Taking trust back takes effect at once, with no card, and resets the count.
it('takes trust back at once and doesn\'t offer again until ten new approvals, though a tap can give it back sooner', function () {
    ['repository' => $repository] = githubWritable();
    $github = fakeGitHub()->acceptsWrites();
    approvedComments($repository, 10);
    TrustGrant::factory()->for($repository)->create();
    travel(1)->minutes();

    [$told] = donnaCalls([['revoke_trust', ['where' => 'fibermade-app', 'kind' => 'comment']]], said: 'Ask me before commenting again.');

    expect($told)->toContain('Done, at once')
        ->and(TrustGrant::query()->sole())->state->toBe(TrustGrantState::Revoked)->revoked_at->not->toBeNull()
        ->and(Action::query()->pending()->count())->toBe(0)
        ->and(Action::query()->latest('id')->first())->type->toBe(ActionType::TrustRevoke)->summary->toBe('Trust taken back: comments on fibermade-app');

    donnaCalls([comment()]);

    expect(Action::query()->latest('id')->first()->status)->toBe(ActionStatus::Pending)
        ->and($github->written())->toBe([])
        // The ten that earned the old grant are still in the log, and count for nothing now.
        ->and(answerTo('Morning.')[1]->prompt)->not->toContain('Offer, in a line');

    travel(1)->minutes();
    approvedComments($repository, 10);
    expect(answerTo('Morning.')[1]->prompt)->toContain('Offer, in a line');
});

it('gives trust back on a tap without waiting for ten', function () {
    ['repository' => $repository] = githubWritable();
    fakeGitHub();
    TrustGrant::factory()->for($repository)->create(['state' => TrustGrantState::Revoked, 'revoked_at' => now()->subDay()]);

    donnaCalls([['grant_trust', ['repository' => 'fibermade-app', 'kind' => 'comment']]], said: 'Go back to handling comments yourself.');
    joshTaps(Action::query()->sole())->assertOk()->assertJsonPath('data.status', 'executed');

    expect(TrustGrant::query()->granted()->sole()->repository_id)->toBe($repository->id);
});

it('takes trust back in every repo a project or an account holds now, and in none added later', function (string $where) {
    githubWritable();
    fakeGitHub();
    $project = Project::factory()->create(['name' => 'Pattern']);
    $api = Repository::factory()->named('format-api', 'ptrnformat')->create(['project_id' => $project->id]);
    $parser = Repository::factory()->named('pattern-parser', 'ptrnformat')->create(['project_id' => $project->id]);
    $elsewhere = Repository::factory()->named('donna')->create();
    collect([$api, $parser, $elsewhere])->each(fn (Repository $repository) => TrustGrant::factory()->for($repository)->create());

    donnaCalls([['revoke_trust', ['where' => $where]]], said: "Check with me before anything in {$where}.");

    $later = Repository::factory()->named('format-site', 'ptrnformat')->create(['project_id' => $project->id]);

    expect(TrustGrant::query()->granted()->pluck('repository_id')->all())->toBe([$elsewhere->id])
        ->and(TrustGrant::where('repository_id', $later->id)->count())->toBe(0);
})->with(['a project' => 'Pattern', 'an account' => 'ptrnformat']);

// What she writes in a public repo is visible to anyone, so it is never silent. A label carries no words of hers.
it('still asks before a comment or an issue in a public repo that holds a grant, and not before a label', function () {
    ['repository' => $repository] = githubWritable(private: false);
    $github = fakeGitHub()->acceptsWrites(['ready']);
    orcDefinesLabels(['ready' => 'Ready to ship']);
    collect([ActionType::GitHubComment, ActionType::GitHubIssueCreate, ActionType::GitHubLabel])
        ->each(fn (ActionType $type) => TrustGrant::factory()->of($type)->for($repository)->create());

    donnaCalls([
        comment(),
        ['github_create_issue', ['repository' => 'fibermade-app', 'title' => 'Import times out', 'goal' => 'The import should cope with 180 products.']],
        ['github_label', ['repository' => 'fibermade-app', 'number' => 42, 'add' => ['ready']]],
    ]);

    expect(Action::orderBy('id')->pluck('status', 'type')->all())->toBe([
        'github.comment' => ActionStatus::Pending,
        'github.issue.create' => ActionStatus::Pending,
        'github.label' => ActionStatus::Executed,
    ])->and(array_column($github->written(), 1))->toBe(['/repos/joshevensen/fibermade-app/issues/42/labels']);
});

it('stops posting silently in a repo that becomes public, and never offers or grants it there', function () {
    ['repository' => $repository] = githubWritable();
    $github = fakeGitHub()->acceptsWrites();
    approvedComments($repository, 10);
    TrustGrant::factory()->for($repository)->create();

    $repository->update(['private' => false]);

    donnaCalls([comment()]);
    expect(Action::query()->latest('id')->first()->status)->toBe(ActionStatus::Pending)
        ->and($github->written())->toBe([]);

    TrustGrant::query()->update(['state' => TrustGrantState::Declined]);
    [$told] = donnaCalls([['grant_trust', ['repository' => 'fibermade-app', 'kind' => 'comment']]]);

    expect($told)->toContain('is a public repo')
        ->and(Action::where('type', ActionType::TrustGrant)->count())->toBe(0)
        ->and(answerTo('Morning.')[1]->prompt)->not->toContain('Offer, in a line');
});

// A mention always asks: it notifies a real person. The check is on the text that will be posted.
it('asks before text that mentions someone or points at another issue even under trust, and only then', function (array $call, bool $asks) {
    ['repository' => $repository] = githubWritable();
    fakeGitHub()->acceptsWrites();
    collect([ActionType::GitHubComment, ActionType::GitHubIssueCreate])->each(fn (ActionType $type) => TrustGrant::factory()->of($type)->for($repository)->create());

    donnaCalls([$call]);

    expect(Action::query()->sole()->status)->toBe($asks ? ActionStatus::Pending : ActionStatus::Executed);
})->with([
    'no mention' => [comment('Looks good, shipping Tuesday.'), false],
    'an @mention' => [comment('@sam is the export ready to send over?'), true],
    'a team' => [comment('Over to @ptrnformat/maintainers for a look.'), true],
    'an email address' => [comment('Send the export to josh@example.com when it is ready.'), false],
    'a name in backticks' => [comment('Run it as `@sam` would: `php artisan import --as=@sam`.'), false],
    'a name in a code block' => [comment("Config:\n```\nowner: @sam\n```"), false],
    // Only what GitHub itself would treat as code is left out: these look like code to a pattern, and aren't.
    'a fence inside raw HTML' => [comment("<div>\n```\n@sam\n```\n</div>"), true],
    'a fence that is not one' => [comment("```a`b\n@sam can you look\n```"), true],
    'a name after punctuation' => [comment('Thanks.@sam will know.'), true],
    'a name inside an HTML comment' => [comment('Done. <!-- @sam -->'), true],
    'another issue in this repo' => [comment('Same cause as #57.'), true],
    'another repo\'s issue' => [comment('Same cause as ptrnformat/format-api#9.'), true],
    'a link whose address is an issue' => [comment('See [the earlier one](https://github.com/ptrnformat/format-api/issues/9).'), true],
    'a link to a pull request' => [comment('Fixed by https://github.com/joshevensen/fibermade-app/pull/48.'), true],
    'a mention in an issue\'s title' => [['github_create_issue', ['repository' => 'fibermade-app', 'title' => 'Ask @sam for the export', 'goal' => 'Get the studio two export.']], true],
    'an issue with no mention' => [['github_create_issue', ['repository' => 'fibermade-app', 'title' => 'Import times out', 'goal' => 'Cope with 180 products.']], false],
]);

// "Forget that" works on my word, unless the reply read text from outside: then she asks first.
it('waits for Josh\'s tap to forget a fact when the reply read GitHub text, and forgets it on the tap', function () {
    githubWritable();
    fakeGitHub();
    $fact = Fact::factory()->create(['statement' => 'The alarm code is 4471.']);

    [, $told] = donnaCalls([
        ['read_issue', ['repository' => 'fibermade-app', 'number' => 42]],
        ['forget_fact', ['fact_id' => $fact->id]],
    ]);

    $card = Action::query()->sole();

    expect($told)->toContain('waits for Josh\'s tap')
        ->and($card)->status->toBe(ActionStatus::Pending)->read_outside_text->toBeTrue()->payload->toBe(['fact_id' => $fact->id])
        ->and(Fact::query()->whereKey($fact->id)->exists())->toBeTrue();

    joshTaps($card)->assertOk()->assertJsonPath('data.status', 'executed');

    expect(Fact::query()->whereKey($fact->id)->exists())->toBeFalse();
});
