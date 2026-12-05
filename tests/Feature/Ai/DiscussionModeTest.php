<?php

use App\Ai\Agents\Donna;
use App\Ai\DiscussionMode;
use App\Enums\MessageAuthor;
use App\Jobs\EmbedMessage;
use App\Jobs\GenerateReply;
use App\Jobs\TagTopics;
use App\Memory\ContextBuilder;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Providers\Tools\ProviderTool;
use Laravel\Ai\Providers\Tools\ToolSearch;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/**
 * The names of every tool Donna is given for a reply, deferred bundles included.
 *
 * @return list<string>
 */
function toolsGivenFor(bool $discussion): array
{
    $message = Message::factory()->create(['body' => 'Hello.']);
    $reply = Message::factory()->pending()->create(['in_reply_to_id' => $message->id, 'meta' => $discussion ? ['discussion' => true] : null]);

    return collect((new Donna(app(ContextBuilder::class)->build($message), $message, $reply))->tools())
        ->flatMap(fn (object $tool): array => $tool instanceof ToolSearch ? $tool->tools : [$tool])
        ->reject(fn (object $tool): bool => $tool instanceof ProviderTool)
        ->map(fn (object $tool): string => $tool->name())
        ->values()
        ->all();
}

// AC-5, AC-6: a prompt rule isn't enforcement, so what she can call is what changes.
it('does not give her a file tool or an outside write while discussion mode is on, and gives them back when it is off', function () {
    donnaExists();
    githubConnected();
    fakeEmbeddings();

    $on = toolsGivenFor(true);
    $off = toolsGivenFor(false);

    $withheld = ['create_file', 'edit_file', 'rename_file', 'keep_file', 'link_file', 'delete_file', 'restore_file', 'revert_file', 'github_comment'];

    expect($on)->not->toContain(...$withheld)
        ->and($off)->toContain(...$withheld)
        // Reading, memory, people, projects, character, flagging a reply and linking a repository stay.
        ->and($on)->toContain('read_file', 'list_files', 'remember', 'save_person', 'propose_project', 'update_project', 'propose_character_change', 'flag_reply', 'link_repository')
        ->and(array_values(array_diff($off, $on)))->toEqualCanonicalizing($withheld);
});

// AC-7
it('tells her not to recommend changes while the mode is on, and not otherwise', function () {
    donnaExists();
    fakeEmbeddings();
    $message = Message::factory()->create(['body' => 'Hello.']);
    $context = app(ContextBuilder::class)->build($message);

    $on = new Donna($context, $message, Message::factory()->pending()->create(['meta' => ['discussion' => true]]));
    $off = new Donna($context, $message, Message::factory()->pending()->create());

    expect($on->instructions())->toContain(DiscussionMode::INSTRUCTION)
        ->and($off->instructions())->not->toContain(DiscussionMode::INSTRUCTION);
});

// AC-3, AC-4
it('keeps the mode on the server, returns it, and sends nothing when it changes', function () {
    Queue::fake([GenerateReply::class]);
    actingAs($user = User::factory()->create());

    putJson('/api/v1/me/discussion', ['on' => true])->assertOk()->assertJsonPath('data.discussion', true);

    expect($user->fresh()->discussion_mode)->toBeTrue();
    $this->getJson('/api/v1/me')->assertJsonPath('data.discussion', true);

    putJson('/api/v1/me/discussion', ['on' => false])->assertOk()->assertJsonPath('data.discussion', false);

    expect(Message::count())->toBe(0);
    Queue::assertNothingPushed();
});

// AC-2, AC-9
it('flags his message and her reply while the mode is on, and nothing sent after it is off', function () {
    Queue::fake([GenerateReply::class]);
    actingAs(User::factory()->create());

    putJson('/api/v1/me/discussion', ['on' => true]);

    foreach (['One.', 'Two.'] as $body) {
        postJson('/api/v1/messages', ['body' => $body, 'source' => 'web'])
            ->assertAccepted()
            ->assertJsonPath('data.message.discussion', true)
            ->assertJsonPath('data.reply.discussion', true);
    }

    putJson('/api/v1/me/discussion', ['on' => false]);

    postJson('/api/v1/messages', ['body' => 'Three.', 'source' => 'web'])
        ->assertJsonPath('data.message.discussion', false)
        ->assertJsonPath('data.reply.discussion', false);

    expect(Message::where('meta->discussion', true)->count())->toBe(4)
        ->and(Message::where('author', MessageAuthor::Donna)->where('meta->discussion', true)->count())->toBe(2);
});

it('keeps the flag on the reply when it is finished', function () {
    donnaExists();
    fakeEmbeddings();
    Queue::fake([EmbedMessage::class, TagTopics::class]);
    Donna::fake(['Let us talk it through.']);

    $reply = pendingReplyTo('Should I rename it?');
    $reply->update(['meta' => ['discussion' => true]]);

    GenerateReply::dispatchSync($reply);

    expect($reply->fresh()->meta['discussion'])->toBeTrue();
});
