<?php

use App\Ai\Agents\Donna;
use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Enums\TrustGrantState;
use App\Jobs\EmbedMessage;
use App\Jobs\GenerateReply;
use App\Jobs\TagTopics;
use App\Models\Action;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Repository;
use App\Models\TrustGrant;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Responses\Data\ToolCall;

use function Pest\Laravel\actingAs;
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

/**
 * The offers to stop asking that her next reply is told to make, as "kind in repo".
 *
 * @return list<string>
 */
function offersShesToldToMake(): array
{
    return answerTo('Morning.')[1]->memory->trustOffers
        ->map(fn (array $offer): string => "{$offer['type']->value} in {$offer['repository']->name} ({$offer['approved']})")
        ->all();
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

    expect(offersShesToldToMake())->toBe([]);

    approvedComments($repository, 1);

    expect(offersShesToldToMake())->toBe(['github.comment in fibermade-app (10)'])
        ->and(TrustGrant::query()->sole())->state->toBe(TrustGrantState::Offered)->action_type->toBe(ActionType::GitHubComment)
        ->and(offersShesToldToMake())->toBe([]);

    // Not repeated until another ten after that.
    travel(1)->minutes();
    approvedComments($repository, 10);

    expect(offersShesToldToMake())->toBe(['github.comment in fibermade-app (10)']);
});

// A decline, or a draft I had her change, starts the count again. It is his latest word that counts, whenever she proposed it.
it('starts the count again after a decline or a changed draft', function (Closure $interruption) {
    ['repository' => $repository] = githubWritable();
    approvedComments($repository, 6);
    travel(1)->minutes();
    $interruption($repository);
    travel(1)->minutes();
    approvedComments($repository, 9);

    expect(offersShesToldToMake())->toBe([]);

    approvedComments($repository, 1);

    expect(offersShesToldToMake())->toBe(['github.comment in fibermade-app (10)']);
})->with([
    'a decline' => [fn (Repository $repository) => Action::factory()->declined()->for($repository)->create()],
    'a changed draft, approved' => [function (Repository $repository) {
        $first = Action::factory()->for($repository)->create(['status' => ActionStatus::Superseded, 'decided_at' => now()]);
        Action::factory()->approved()->for($repository)->create(['supersedes_id' => $first->id]);
    }],
]);

it('does not offer right after he declines a card that had been waiting through ten approvals', function () {
    ['repository' => $repository] = githubWritable();
    $waiting = Action::factory()->for($repository)->create();
    approvedComments($repository, 10);
    travel(1)->minutes();

    joshTaps($waiting, 'decline')->assertOk();

    expect(offersShesToldToMake())->toBe([]);
});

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
        ->and(offersShesToldToMake())->toBe([]);

    travel(1)->minutes();
    approvedComments($repository, 10);
    expect(offersShesToldToMake())->toBe(['github.comment in fibermade-app (10)']);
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
        ->and(offersShesToldToMake())->toBe([]);
});

// A mention always asks: it notifies a real person. What counts as one is `Pings` (tests/Unit/Actions/PingsTest.php).
it('asks before text that mentions someone even under trust, and only then', function (array $call, bool $asks) {
    ['repository' => $repository] = githubWritable();
    fakeGitHub()->acceptsWrites();
    collect([ActionType::GitHubComment, ActionType::GitHubIssueCreate])->each(fn (ActionType $type) => TrustGrant::factory()->of($type)->for($repository)->create());

    donnaCalls([$call]);

    expect(Action::query()->sole()->status)->toBe($asks ? ActionStatus::Pending : ActionStatus::Executed);
})->with([
    'no mention' => [comment('Looks good, shipping Tuesday.'), false],
    'an @mention' => [comment('@sam is the export ready to send over?'), true],
    'a mention in an issue\'s title' => [['github_create_issue', ['repository' => 'fibermade-app', 'title' => 'Ask @sam for the export', 'goal' => 'Get the studio two export.']], true],
    'an issue with no mention' => [['github_create_issue', ['repository' => 'fibermade-app', 'title' => 'Import times out', 'goal' => 'Cope with 180 products.']], false],
]);

// Risk 3: a reply that fails after she posted under trust is written again. It must not post twice.
it('posts once under trust when the reply it was posted in is written again', function () {
    ['repository' => $repository] = githubWritable();
    TrustGrant::factory()->for($repository)->create();
    $github = fakeGitHub()->acceptsWrites();
    $reply = pendingReplyTo('Tell #42 that studio two goes first.');
    $call = new ToolCall('call_1', 'github_comment', comment()[1]);

    Donna::fake([$call, '']);
    expect(fn () => app()->call([new GenerateReply($reply), 'handle']))->toThrow(RuntimeException::class, 'empty reply');

    Donna::fake([$call, 'Done.']);
    GenerateReply::dispatchSync($reply->refresh());

    expect($github->written())->toHaveCount(1)
        ->and(Action::query()->sole()->status)->toBe(ActionStatus::Executed)
        ->and($reply->refresh()->body)->toContain('Commented on fibermade-app #42.');
});

// Nothing she posts is silent, even when the reply it happened in never gets written.
it('says what she had already posted under trust when the reply fails for good', function () {
    ['repository' => $repository] = githubWritable();
    TrustGrant::factory()->for($repository)->create();
    fakeGitHub()->acceptsWrites();
    $reply = pendingReplyTo('Tell #42 that studio two goes first.');
    Donna::fake([new ToolCall('call_1', 'github_comment', comment()[1]), '']);
    rescue(fn () => app()->call([new GenerateReply($reply), 'handle']), report: false);

    (new GenerateReply($reply))->failed(new RuntimeException('Out of retries.'));

    actingAs(User::first())->getJson("/api/v1/messages/{$reply->id}")->assertOk()
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.did.0', fn (string $line): bool => str_starts_with($line, 'Commented on fibermade-app #42.'));
});

// Text she read can't have her post everywhere at once: past a few in one reply, the rest wait.
it('posts only so many times without asking in one reply, and leaves the rest waiting', function () {
    ['repository' => $repository] = githubWritable();
    TrustGrant::factory()->for($repository)->create();
    $github = fakeGitHub()->acceptsWrites();

    donnaCalls(array_map(fn (int $n): array => comment("Note {$n}."), range(1, 7)));

    expect(Action::where('status', ActionStatus::Executed)->count())->toBe(5)
        ->and(Action::query()->pending()->count())->toBe(2)
        ->and($github->written())->toHaveCount(5);
});

it('marks the offer declined when Josh taps Keep asking, and declines a waiting card when he takes trust back', function () {
    ['repository' => $repository] = githubWritable();
    fakeGitHub();

    donnaCalls([['grant_trust', ['repository' => 'fibermade-app', 'kind' => 'comment']]]);
    joshTaps(Action::query()->sole(), 'decline')->assertOk();

    expect(TrustGrant::query()->sole()->state)->toBe(TrustGrantState::Declined);

    donnaCalls([['grant_trust', ['repository' => 'fibermade-app', 'kind' => 'label']]]);
    $card = Action::query()->pending()->sole();
    donnaCalls([['revoke_trust', ['where' => 'fibermade-app']]], said: 'Actually, keep asking me about everything there.');

    expect($card->refresh()->status)->toBe(ActionStatus::Declined)
        ->and(TrustGrant::query()->granted()->count())->toBe(0);
});

// An approval never expires, so what it would grant may no longer be grantable.
it('grants nothing when the repo went public while the card was waiting', function () {
    ['repository' => $repository] = githubWritable();
    fakeGitHub();
    donnaCalls([['grant_trust', ['repository' => 'fibermade-app', 'kind' => 'comment']]]);

    $repository->update(['private' => false]);

    joshTaps(Action::query()->sole())->assertOk()->assertJsonPath('data.status', 'failed')->assertJsonPath('data.error', fn (string $error): bool => str_contains($error, 'is public now'));

    expect(TrustGrant::query()->granted()->count())->toBe(0);
});

it('takes trust back in a project\'s repos even when one of them shares the project\'s name', function () {
    githubWritable();
    $project = Project::factory()->create(['name' => 'Donna']);
    $named = Repository::factory()->named('donna')->create(['project_id' => $project->id]);
    $other = Repository::factory()->named('donna-ios')->create(['project_id' => $project->id]);
    collect([$named, $other])->each(fn (Repository $repository) => TrustGrant::factory()->for($repository)->create());

    donnaCalls([['revoke_trust', ['where' => 'Donna']]], said: 'Check with me before anything in Donna.');

    expect(TrustGrant::query()->granted()->count())->toBe(0);
});
