<?php

use App\Ai\Agents\Donna;
use App\Enums\MessageStatus;
use App\Jobs\EmbedMessage;
use App\Jobs\GenerateReply;
use App\Jobs\TagTopics;
use App\Models\Fact;
use App\Models\Message;
use App\Models\Project;
use App\Models\RetrievalSnapshot;
use App\Models\Topic;
use Illuminate\Support\Facades\Queue;

/*
 | The retrieval snapshot (task 4, AC-5): with each reply, every candidate
 | retrieval considered — IDs and scores only — and why each was kept or not,
 | so Claude Code can see what Donna's memory search did.
 */

beforeEach(function () {
    Queue::fake([EmbedMessage::class, TagTopics::class]);
    config(['donna.context.recent_messages' => 0]);
    donnaExists();
});

/**
 * The snapshot stored with a reply.
 *
 * @return array<string, list<array<string, mixed>>>
 */
function storedSnapshot(Message $reply): array
{
    $data = RetrievalSnapshot::query()->where('message_id', $reply->id)->sole()->data;

    return is_array($data) ? $data : json_decode($data, associative: true);
}

/**
 * Have Donna answer Josh through the real reply job, and return the snapshot stored with her reply.
 *
 * @return array<string, list<array<string, mixed>>>
 */
function retrievalSnapshotFor(string $body): array
{
    Donna::fake(['Okay.']);

    $reply = pendingReplyTo($body);

    GenerateReply::dispatchSync($reply);

    return storedSnapshot($reply);
}

/**
 * @param  list<array<string, mixed>>  $entries
 * @return array<string, mixed>
 */
function candidate(array $entries, int $id): array
{
    return collect($entries)->firstWhere('id', $id) ?? throw new RuntimeException("Candidate {$id} was not recorded.");
}

// AC-5b: more candidates than the limit and the budget allow; each recorded, ranked, with the right reason.
it('records every fact candidate ranked best first, as kept, cut by the limit or dropped for the budget', function () {
    config(['donna.context.related_facts' => 2, 'donna.context.memory_token_budget' => 250]);
    fakeEmbeddings(['yarn' => 1]);
    $leaning = embedding(1);
    $leaning[2] = 0.3;
    $further = embedding(1);
    $further[3] = 1.0;
    $furthest = embedding(1);
    $furthest[4] = 2.0;

    // Found by meaning and by words, and short: it fits.
    $kept = Fact::factory()->create(['statement' => 'Yarn margins are thin.', 'embedding' => embedding(1)]);
    // Second best, inside the limit, but too long for what is left of the budget.
    $overBudget = Fact::factory()->create(['statement' => 'Yarn prices rose in spring. '.str_repeat('filler ', 150), 'embedding' => $leaning]);
    // Found by meaning alone, further off: beyond the limit of two.
    $beyondLimit = Fact::factory()->create(['statement' => 'Keyboards are a money pit.', 'embedding' => $further]);
    $alsoBeyond = Fact::factory()->create(['statement' => 'The dentist moved to Friday.', 'embedding' => $furthest]);

    $snapshot = retrievalSnapshotFor('How are yarn margins?');
    $facts = $snapshot['facts'];
    $scores = array_column($facts, 'score');
    $descending = $scores;
    rsort($descending);

    expect(array_keys($snapshot))->toEqualCanonicalizing(['exchanges', 'facts', 'chunks', 'sources'])
        ->and(array_column($facts, 'outcome', 'id'))->toEqual([
            $kept->id => 'kept',
            $overBudget->id => 'dropped_by_budget',
            $beyondLimit->id => 'cut_by_limit',
            $alsoBeyond->id => 'cut_by_limit',
        ])
        ->and(array_slice(array_column($facts, 'id'), 0, 2))->toBe([$kept->id, $overBudget->id])
        ->and($scores)->toBe($descending)
        ->and(candidate($facts, $kept->id)['found_by'])->toEqualCanonicalizing(['meaning', 'words'])
        ->and(candidate($facts, $beyondLimit->id)['found_by'])->toBe(['meaning'])
        ->and(array_unique(array_column($facts, 'project_boost')))->toBe([false])
        ->and(json_encode($snapshot))->not->toContain('Yarn margins')->not->toContain('filler');
});

// AC-5: whether each candidate got the project boost; for exchanges the ID is the message the search matched.
it('records which candidates got the project boost, for facts and for past exchanges', function () {
    fakeEmbeddings();
    $topic = Topic::factory()->create(['name' => 'Yarn shows']);
    Project::factory()->hasAttached($topic)->create(['name' => 'Fibermade']);
    $elsewhere = Fact::factory()->create(['statement' => 'Booth fees at the festival went up.']);
    $linked = Fact::factory()->hasAttached($topic, relationship: 'topics')->create(['statement' => 'Booth sales doubled at the last show.']);
    $elsewhereMessage = Message::factory()->create(['body' => 'Booth setup takes two hours.']);
    $linkedMessage = Message::factory()->hasAttached($topic)->create(['body' => 'Booth layout needs a rethink.']);

    $snapshot = retrievalSnapshotFor('Thinking about the Fibermade booth.');

    expect(candidate($snapshot['facts'], $linked->id)['project_boost'])->toBeTrue()
        ->and(candidate($snapshot['facts'], $elsewhere->id)['project_boost'])->toBeFalse()
        ->and(candidate($snapshot['exchanges'], $linkedMessage->id)['project_boost'])->toBeTrue()
        ->and(candidate($snapshot['exchanges'], $elsewhereMessage->id))->toMatchArray(['project_boost' => false, 'outcome' => 'kept']);
});

// AC-5: recording must never fail or delay a reply. If storing the snapshot errors, the reply goes out without one.
it('still completes the reply when its snapshot cannot be stored', function () {
    fakeEmbeddings();
    Fact::factory()->create();
    RetrievalSnapshot::saving(fn () => throw new RuntimeException('The snapshot could not be stored.'));
    Donna::fake(['Morning, Josh.']);
    $reply = pendingReplyTo('Morning.');

    GenerateReply::dispatchSync($reply);

    expect($reply->refresh())
        ->status->toBe(MessageStatus::Complete)
        ->body->toBe('Morning, Josh.')
        ->and(RetrievalSnapshot::query()->count())->toBe(0);
});

// AC-5: a retried reply records what that attempt retrieved, in place of the first attempt's snapshot.
it('replaces the snapshot when a reply is generated again', function () {
    fakeEmbeddings();
    // Found by meaning: every text is on the same axis.
    $first = Fact::factory()->create(['embedding' => embedding(0)]);
    Donna::fake(['Okay.', 'Okay again.']);
    $reply = pendingReplyTo('Morning.');
    GenerateReply::dispatchSync($reply);

    $second = Fact::factory()->create(['embedding' => embedding(0)]);
    $reply->refresh()->update(['status' => MessageStatus::Pending, 'body' => '']);
    GenerateReply::dispatchSync($reply->refresh());

    expect(RetrievalSnapshot::query()->where('message_id', $reply->id)->count())->toBe(1)
        ->and(array_column(storedSnapshot($reply)['facts'], 'id'))->toEqualCanonicalizing([$first->id, $second->id]);
});
