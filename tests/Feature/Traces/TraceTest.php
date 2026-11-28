<?php

use App\Enums\CostPurpose;
use App\Extraction\BatchResult;
use App\Jobs\EmbedMessage;
use App\Jobs\GenerateReply;
use App\Jobs\PollExtractions;
use App\Jobs\StartExtraction;
use App\Jobs\TagTopics;
use App\Models\Cost;
use App\Models\ExtractionRun;
use App\Models\Message;
use App\Models\Trace;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\artisan;
use function Pest\Laravel\travelTo;

it('traces a reply\'s model call: the body sent, the response, and each tool call with its error code', function () {
    Queue::fake([EmbedMessage::class, TagTopics::class]);
    donnaExists();
    fakeEmbeddings();
    $reply = pendingReplyTo('Read https://example.com/a for me.');

    Http::fake(['api.anthropic.com/v1/messages' => Http::response([
        'id' => 'msg_1',
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-sonnet-5-5',
        'content' => [
            ['type' => 'server_tool_use', 'id' => 'srvtoolu_1', 'name' => 'web_fetch', 'input' => ['url' => 'https://example.com/a']],
            ['type' => 'web_fetch_tool_result', 'tool_use_id' => 'srvtoolu_1', 'content' => ['type' => 'web_fetch_tool_result_error', 'error_code' => 'max_uses_exceeded']],
            ['type' => 'text', 'text' => 'I couldn\'t open it.'],
        ],
        'stop_reason' => 'end_turn',
        'usage' => ['input_tokens' => 1_000, 'output_tokens' => 50],
    ])]);

    GenerateReply::dispatchSync($reply);

    $trace = Trace::where('purpose', CostPurpose::Reply)->sole();

    expect($trace)
        ->trigger_id->toBe($reply->in_reply_to_id)
        ->cost_id->toBe(Cost::where('purpose', CostPurpose::Reply)->sole()->id)
        ->step->toBe(0)
        ->error->toBeNull()
        ->tool_calls->toEqual([['name' => 'web_fetch', 'input' => ['url' => 'https://example.com/a'], 'error' => 'max_uses_exceeded']])
        ->and($trace->request['model'])->toBe('claude-sonnet-5-5')
        ->and(last($trace->request['messages'])['content'][0]['text'])->toEndWith('Read https://example.com/a for me.')
        ->and($trace->response['id'])->toBe('msg_1');
});

it('traces a call the provider rejected, with what was sent and the error, at no cost', function () {
    Queue::fake([EmbedMessage::class, TagTopics::class]);
    donnaExists();
    fakeEmbeddings();
    $reply = pendingReplyTo('Are you there?');

    Http::fake(['api.anthropic.com/v1/messages' => Http::response(
        ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']],
        529,
    )]);

    rescue(fn () => GenerateReply::dispatchSync($reply), report: false);

    $trace = Trace::where('purpose', CostPurpose::Reply)->sole();

    expect($trace)
        ->cost_id->toBeNull()
        ->error->toContain('Overloaded')
        ->and($trace->request['model'])->toBe('claude-sonnet-5-5')
        ->and($trace->response['error']['type'])->toBe('overloaded_error');
});

it('traces an embeddings call with its texts but not its vectors', function () {
    Queue::fake([TagTopics::class]);
    fakeEmbeddings();
    $message = Message::factory()->create(['body' => 'Fibermade pricing is going to $29.']);

    EmbedMessage::dispatchSync($message);

    expect(Trace::where('purpose', CostPurpose::Embedding)->sole())
        ->trigger_id->toBe($message->id)
        ->request->toBe(['input' => ['Fibermade pricing is going to $29.'], 'dimensions' => config('donna.models.embedding.dimensions')])
        ->response->toBe(['embeddings' => 1, 'input_tokens' => Cost::sole()->input_tokens]);
});

it('traces each batched request when it is submitted and fills in its result when the batch ends', function () {
    donnaExists();
    $batches = fakeBatches();
    Message::factory()->create(['body' => 'Kristen wants to do the Houston show.', 'created_at' => '2026-11-24 15:00:00']);
    travelTo('2026-11-25 09:00:00');

    StartExtraction::dispatchSync();

    $run = ExtractionRun::sole();
    $pending = Trace::sole();

    expect($pending)
        ->trigger_id->toBe($run->id)
        ->invocation_id->toBe('day-2026-11-24')
        ->response->toBeNull()
        ->and($pending->request['messages'][0]['content'])->toContain('Kristen wants to do the Houston show.');

    $batches->finish($run->batch_id, [new BatchResult('day-2026-11-24', null, 'claude-sonnet-5-5', 20_000, 2_000, error: 'The model stopped with [max_tokens].')]);

    PollExtractions::dispatchSync();

    expect($pending->refresh())
        ->cost_id->toBe(Cost::where('purpose', CostPurpose::Extraction)->sole()->id)
        ->response->toBe(['output' => null])
        ->error->toBe('The model stopped with [max_tokens].');
});

it('prunes traces once they are older than the retention window', function () {
    $old = Trace::factory()->create(['created_at' => now()->subDays(91)]);
    $recent = Trace::factory()->create(['created_at' => now()->subDays(89)]);

    artisan('model:prune', ['--model' => [Trace::class]])->assertSuccessful();

    expect(Trace::pluck('id')->all())->toBe([$recent->id])
        ->and($old->fresh())->toBeNull();
});
