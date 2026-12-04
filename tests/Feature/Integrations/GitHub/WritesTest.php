<?php

use App\Integrations\GitHub\Jobs\CatchUp;
use App\Models\Action;
use App\Models\Comment;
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

// Limits: a comment can be at most 65,536 characters.
it('refuses text over GitHub\'s limit before proposing it', function () {
    githubWritable();
    fakeGitHub();

    [$tooLong] = donnaCalls([['github_comment', ['repository' => 'fibermade-app', 'number' => 42, 'body' => str_repeat('a', 65537)]]]);

    expect($tooLong)->toContain('at most 65,536 characters')
        ->and(Action::query()->count())->toBe(0);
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
