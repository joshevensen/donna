<?php

use App\Ai\Agents\Donna;
use App\Ai\Agents\TopicTagger;
use App\Ai\EvalMode;
use App\Enums\MessageAuthor;
use App\Jobs\EmbedMessage;
use App\Jobs\EmbedMissing;
use App\Jobs\GenerateReply;
use App\Jobs\StartExtraction;
use App\Jobs\TagTopics;
use App\Memory\Context\RelatedExchange;
use App\Memory\ContextBuilder;
use App\Models\EvalCase;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Messages\Message as Turn;
use Laravel\Ai\Providers\Tools\ProviderTool;
use Laravel\Ai\Providers\Tools\ToolSearch;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/**
 * An exchange from eval mode, about the zebra, with both halves embedded so
 * only the mode can keep it out.
 */
function evalExchange(): Message
{
    $said = Message::factory()->create(['body' => 'That zebra reply was padded.', 'meta' => ['eval' => true], 'embedding' => embedding(3), 'created_at' => now()->subMinutes(5)]);

    return Message::factory()->replyTo($said)->create(['body' => 'Noted: the zebra one ran long.', 'meta' => ['eval' => true], 'embedding' => embedding(3), 'created_at' => now()->subMinutes(5)]);
}

/**
 * @return list<string>
 */
function toolNamesFor(Message $reply): array
{
    $message = $reply->inReplyTo ?? Message::factory()->create(['body' => 'Hello.']);

    return collect((new Donna(app(ContextBuilder::class)->build($message), $message, $reply))->tools())
        ->flatMap(fn (object $tool): array => $tool instanceof ToolSearch ? $tool->tools : [$tool])
        ->map(fn (object $tool): string => $tool instanceof ProviderTool ? $tool::class : $tool->name())
        ->values()
        ->all();
}

// Story 1: nothing said in eval mode becomes memory or extraction input.
it('keeps what was said in eval mode out of memory', function (Closure $check) {
    donnaExists();
    fakeEmbeddings(['zebra' => 3]);

    $check(evalExchange());
})->with([
    'embedding' => [function (Message $reply) {
        Queue::fake([EmbedMessage::class, TagTopics::class]);
        Donna::fake(['Okay.']);
        $pending = pendingReplyTo('Was the zebra one long?');
        $pending->inReplyTo->update(['meta' => ['eval' => true]]);
        $pending->update(['meta' => ['eval' => true]]);
        $plain = Message::factory()->create(['body' => 'An ordinary message.']);

        GenerateReply::dispatchSync($pending);
        EmbedMissing::dispatchSync();

        expect($pending->inReplyTo->fresh()->embedding)->toBeNull()
            ->and($plain->fresh()->embedding)->not->toBeNull();
        Queue::assertNotPushed(EmbedMessage::class);
        Queue::assertNotPushed(TagTopics::class);
    }],
    'retrieval' => [function (Message $reply) {
        Queue::fake([EmbedMessage::class, TagTopics::class]);
        // Past the recent turns, where only retrieval could bring it back.
        config(['donna.context.recent_messages' => 2]);
        Message::factory()->count(2)->create(['body' => 'Something else.']);

        [, $context] = answerTo('Tell me about the zebra.');

        expect($context->memory->exchanges->map(fn (RelatedExchange $exchange): int => $exchange->message->id))->not->toContain($reply->in_reply_to_id);
    }],
    'recent turns' => [function (Message $reply) {
        Queue::fake([EmbedMessage::class, TagTopics::class]);
        [, $context] = answerTo('Anything new?');

        expect(collect($context->turns)->map(fn (Turn $turn): string => (string) $turn->content)->implode("\n"))->not->toContain('zebra');
    }],
    'tagging' => [function (Message $reply) {
        TopicTagger::fake();

        TagTopics::dispatchSync($reply->inReplyTo, $reply);

        TopicTagger::assertNeverPrompted();
    }],
    'extraction' => [function (Message $reply) {
        $batches = fakeBatches();
        Message::factory()->create(['body' => 'Fibermade pricing is going to $29.', 'created_at' => now()->subMinutes(5)]);

        StartExtraction::dispatchSync();

        expect(collect($batches->submitted)->flatten()->pluck('prompt')->implode("\n"))
            ->toContain('Fibermade pricing')
            ->not->toContain('zebra');
    }],
]);

// Story 1: what she can't call, she can't do. A prompt rule isn't enforcement.
it('gives her only the eval tools and the ones that read while eval mode is on, and no eval tool otherwise', function () {
    donnaExists();
    githubConnected();
    fakeEmbeddings();

    $on = toolNamesFor(Message::factory()->pending()->create(['meta' => ['eval' => true]]));
    $off = toolNamesFor(Message::factory()->pending()->create());

    expect($on)->toContain('eval_leave', 'recall', 'read_file')
        ->and(array_intersect($on, ['remember', 'correct_fact', 'forget_fact', 'flag_reply', 'save_person', 'create_file', 'edit_file', 'github_comment', 'code_task_create']))->toBeEmpty()
        ->and(collect($on)->filter(fn (string $name): bool => str_contains($name, '\\')))->toBeEmpty()
        ->and($off)->not->toContain('eval_leave')
        ->and($off)->toContain('remember', 'create_file');
});

it('tells her she is in eval mode only while it is on', function () {
    donnaExists();
    fakeEmbeddings();
    $message = Message::factory()->create(['body' => 'Hello.']);
    $context = app(ContextBuilder::class)->build($message);

    expect((new Donna($context, $message, Message::factory()->pending()->create(['meta' => ['eval' => true]])))->instructions())->toContain(EvalMode::INSTRUCTION)
        ->and((new Donna($context, $message, Message::factory()->pending()->create()))->instructions())->not->toContain(EvalMode::INSTRUCTION);
});

// Stories 1 and 2: /eval switches the mode on the server, and entering says what is waiting.
it('keeps the mode on the server, says what is waiting on entering, and flags everything sent while it is on', function () {
    Queue::fake([GenerateReply::class]);
    actingAs($user = User::factory()->create());
    EvalCase::factory()->candidate()->count(2)->create();
    EvalCase::factory()->candidate()->tagging()->create();

    putJson('/api/v1/me/eval', ['on' => true])
        ->assertOk()
        ->assertJsonPath('data.eval', true)
        ->assertJsonPath('message.eval', true)
        ->assertJsonPath('message.author', 'donna')
        ->assertJsonPath('message.body', fn (string $body): bool => str_contains($body, '3 candidates (2 replies and 1 tagging)'));

    // Already on: nothing more is said.
    putJson('/api/v1/me/eval', ['on' => true])->assertJsonPath('message', null);

    postJson('/api/v1/messages', ['body' => 'Next.', 'source' => 'web'])
        ->assertJsonPath('data.message.eval', true)
        ->assertJsonPath('data.reply.eval', true);

    putJson('/api/v1/me/eval', ['on' => false])->assertJsonPath('data.eval', false)->assertJsonPath('message', null);

    postJson('/api/v1/messages', ['body' => 'Back to normal.', 'source' => 'web'])->assertJsonPath('data.message.eval', false);

    expect($user->fresh()->eval_mode)->toBeFalse()
        ->and(Message::where('author', MessageAuthor::Donna)->whereNull('in_reply_to_id')->where('meta->eval', true)->count())->toBe(1);
    Queue::assertPushed(GenerateReply::class, 2);
});

// Story 1: "I'm done" turns it off, through a tool only offered there.
it('leaves eval mode when Josh says he is done', function () {
    donnaExists()['josh']->user->forceFill(['eval_mode' => true])->save();
    fakeEmbeddings();

    [$result] = donnaCalls([['eval_leave', []]], "I'm done.", eval: true);

    expect($result)->toContain('off')
        ->and(User::query()->sole()->eval_mode)->toBeFalse();
});
