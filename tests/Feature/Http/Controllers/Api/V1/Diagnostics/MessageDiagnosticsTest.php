<?php

use App\Enums\ActionType;
use App\Jobs\EmbedMessage;
use App\Jobs\GenerateReply;
use App\Jobs\TagTopics;
use App\Models\Action;
use App\Models\Cost;
use App\Models\Fact;
use App\Models\Message;
use App\Models\RetrievalSnapshot;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

/*
 | The diagnostics API, messages (task 4): what Claude Code reads to see how
 | Donna answered a message. Read-only; only a `diagnostics` token gets in.
 */

beforeEach(function () {
    donnaExists();
    $this->withToken(User::first()->createToken('diagnostics', ['diagnostics'])->plainTextToken);
});

/**
 * @return list<int>
 */
function listedMessageIds(TestResponse $response): array
{
    return collect($response->assertOk()->json('data'))->pluck('id')->all();
}

// AC-1: filtered by date, both ends inclusive, as days in Josh's timezone (America/Chicago), newest first.
it('lists the messages from a range of days in Josh\'s timezone, newest first', function (string $query, array $expected) {
    $messages = [
        'late on the 23rd' => Message::factory()->create(['created_at' => '2026-11-24 05:00:00']),
        'early on the 24th' => Message::factory()->create(['created_at' => '2026-11-24 07:00:00']),
        'late on the 24th' => Message::factory()->create(['created_at' => '2026-11-25 05:00:00']),
        'early on the 25th' => Message::factory()->create(['created_at' => '2026-11-25 07:00:00']),
    ];

    expect(listedMessageIds($this->getJson("/api/v1/diagnostics/messages?{$query}")))
        ->toBe(array_map(fn (string $name): int => $messages[$name]->id, $expected));
})->with([
    'one day' => ['from=2026-11-24&to=2026-11-24', ['late on the 24th', 'early on the 24th']],
    'from a day on' => ['from=2026-11-24', ['early on the 25th', 'late on the 24th', 'early on the 24th']],
    'up to a day' => ['to=2026-11-23', ['late on the 23rd']],
]);

// AC-1: filtered by search text, any part of the body, whatever the case.
it('finds messages by any part of their text, whatever the case', function (string $search, array $expected) {
    $messages = [
        'vendor' => Message::factory()->create(['body' => 'The yarn vendor called back.', 'created_at' => '2026-11-24 15:00:00']),
        'show' => Message::factory()->fromDonna()->create(['body' => 'Your YARN show is Saturday.', 'created_at' => '2026-11-24 16:00:00']),
        'wool' => Message::factory()->create(['body' => 'Wool prices are up.', 'created_at' => '2026-11-24 17:00:00']),
    ];

    expect(listedMessageIds($this->getJson('/api/v1/diagnostics/messages?q='.urlencode($search))))
        ->toBe(array_map(fn (string $name): int => $messages[$name]->id, $expected));
})->with([
    'a word, in another case' => ['Yarn', ['show', 'vendor']],
    'part of two words' => ['ARN VEN', ['vendor']],
]);

// AC-1: the list pages back in time, and says which replies have a retrieval snapshot (AC-5).
it('pages back through messages with a cursor and marks the replies that have a retrieval snapshot', function () {
    $older = Message::factory()->create(['body' => 'Morning.', 'created_at' => '2026-11-24 15:00:00']);
    $recorded = Message::factory()->replyTo($older)->create(['body' => 'Morning, Josh.', 'created_at' => '2026-11-24 15:00:05']);
    RetrievalSnapshot::create(['message_id' => $recorded->id, 'data' => ['exchanges' => [], 'facts' => [], 'chunks' => [], 'sources' => []]]);
    $newest = Message::factory()->create(['body' => 'Back.', 'created_at' => '2026-11-24 18:00:00']);

    $first = $this->getJson('/api/v1/diagnostics/messages?limit=2');

    expect(listedMessageIds($first))->toBe([$newest->id, $recorded->id])
        ->and($first->json('data.0.has_snapshot'))->toBeFalse()
        ->and($first->json('data.1'))->toMatchArray(['author' => 'donna', 'body' => 'Morning, Josh.', 'status' => 'complete', 'has_snapshot' => true]);

    expect(listedMessageIds($this->getJson('/api/v1/diagnostics/messages?limit=2&before='.$first->json('meta.next_before'))))
        ->toBe([$older->id]);
});

// AC-2: everything about one reply, through the real reply job and the real gateway: the context she was given,
// what retrieval kept, the tool she called, her raw reply with its `---`, the action it took, and what it cost.
it('shows the context, retrieval, tool calls, raw reply, actions and cost of a reply, from either half of the exchange', function (string $asked) {
    Queue::fake([EmbedMessage::class, TagTopics::class]);
    fakeEmbeddings();
    $fact = Fact::factory()->create(['statement' => 'Josh books the anniversary dinner in June.']);
    $said = "Got it.\n\n---\n\nAnything else for June?";

    Http::fake(['api.anthropic.com/v1/messages' => Http::sequence()
        ->push(['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-5-5', 'stop_reason' => 'tool_use', 'usage' => ['input_tokens' => 100, 'output_tokens' => 10], 'content' => [
            ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'remember', 'input' => ['statement' => 'Josh and Kristen\'s anniversary is June 3.']],
        ]])
        ->push(['id' => 'msg_2', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-5-5', 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 100, 'output_tokens' => 10], 'content' => [
            ['type' => 'text', 'text' => $said],
        ]])]);

    $reply = pendingReplyTo('Remember this: our anniversary is June 3.');
    GenerateReply::dispatchSync($reply);

    $id = $asked === 'josh' ? $reply->in_reply_to_id : $reply->id;
    $response = $this->getJson("/api/v1/diagnostics/messages/{$id}")->assertOk();

    $charged = Cost::query()->where('trigger_type', 'message')->whereIn('trigger_id', [$reply->id, $reply->in_reply_to_id]);
    $factEntry = collect($response->json('data.retrieval.kinds.facts'))->firstWhere('id', $fact->id);

    expect($response->json('data.message'))->toMatchArray(['id' => $reply->in_reply_to_id, 'body' => 'Remember this: our anniversary is June 3.'])
        ->and($response->json('data.reply.id'))->toBe($reply->id)
        ->and($response->json('data.context.memory_block'))->toContain('Josh books the anniversary dinner in June.')->toEndWith('Remember this: our anniversary is June 3.')
        ->and($response->json('data.context.steps'))->toBe(2)
        ->and($response->json('data.retrieval.recorded'))->toBeTrue()
        ->and($factEntry['outcome'])->toBe('kept')
        ->and($response->json('data.tool_calls'))->toHaveCount(1)
        ->and($response->json('data.tool_calls.0'))->toMatchArray(['step' => 0, 'name' => 'remember', 'input' => ['statement' => 'Josh and Kristen\'s anniversary is June 3.']])
        ->and($response->json('data.raw_reply'))->toBe(['text' => $said, 'contains_separator' => true])
        ->and($response->json('data.actions'))->toHaveCount(1)
        ->and($response->json('data.actions.0'))->toMatchArray(['id' => Action::sole()->id, 'type' => ActionType::MemoryRemember->value])
        ->and($response->json('data.cost'))->toMatchArray(['output_tokens' => 20, 'input_tokens' => (int) $charged->clone()->sum('input_tokens'), 'calls' => $charged->clone()->count()])
        ->and((float) $response->json('data.cost.usd'))->toEqualWithDelta((float) $charged->clone()->sum('usd'), 0.000001);
})->with(['asked with Josh\'s message' => 'josh', 'asked with Donna\'s reply' => 'reply']);

// AC-2: a reply from before snapshots shipped says its retrieval data wasn't recorded.
it('says the retrieval data was not recorded for a reply from before snapshots', function () {
    $reply = Message::factory()->replyTo(Message::factory()->create())->create();

    $response = $this->getJson("/api/v1/diagnostics/messages/{$reply->id}")->assertOk();

    expect($response->json('data.retrieval.recorded'))->toBeFalse()
        ->and($response->json('data.retrieval.note'))->toMatch('/(not|n\'t) (been )?recorded/i');
});

// AC-2: whether she wrote `---` — a line of its own, outside a code block — is why a reply split into bubbles or didn't.
it('says whether the raw reply split itself with ---', function (string $body, bool $splits) {
    $reply = Message::factory()->replyTo(Message::factory()->create())->create(['body' => $body]);

    $this->getJson("/api/v1/diagnostics/messages/{$reply->id}")
        ->assertOk()
        ->assertJsonPath('data.raw_reply.text', $body)
        ->assertJsonPath('data.raw_reply.contains_separator', $splits);
})->with([
    'a separator line' => ["First thought.\n---\nSecond thought.", true],
    'one bubble' => ['Just the one thought.', false],
    'dashes inside a sentence' => ['Prices --- up again.', false],
    'a separator inside a code block' => ["Here:\n```\n---\n```", false],
]);
