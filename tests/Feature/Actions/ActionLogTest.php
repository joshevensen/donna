<?php

use App\Ai\Agents\Donna;
use App\Ai\Contracts\Classified;
use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Enums\MessageAuthor;
use App\Files\FileWriter;
use App\Jobs\EmbedMessage;
use App\Jobs\GenerateReply;
use App\Jobs\TagTopics;
use App\Memory\ContextBuilder;
use App\Models\Action;
use App\Models\CharacterProfile;
use App\Models\Fact;
use App\Models\File;
use App\Models\InterviewArea;
use App\Models\Message;
use App\Models\Person;
use App\Models\Project;
use App\Models\Repository;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Providers\Tools\ProviderTool;
use Laravel\Ai\Providers\Tools\ToolSearch;
use Laravel\Ai\Responses\Data\ToolCall;

// The log (phase-5.md): everything she changes is written to a permanent log, her existing tools included.
it('logs each change one of her tools makes as one action, with a summary written by code', function (Closure $given, string $tool, array $arguments, ActionType $type, string $summary) {
    donnaExists();
    fakeEmbeddings();
    $given();

    donnaCalls([[$tool, $arguments]]);

    expect(Action::query()->sole())
        ->type->toBe($type)
        ->tier->toBe($type->tier())
        ->status->toBe(ActionStatus::Executed)
        ->summary->toMatch($summary)
        ->message_id->toBe(donnasReply()->id)
        ->autonomous->toBeTrue()
        ->executed_at->not->toBeNull();
})->with([
    'remember' => [fn () => null, 'remember', ['statement' => 'Josh ships on Fridays.'], ActionType::MemoryRemember, '/^Remembered fact #\d+$/'],
    'correct_fact' => [fn () => Fact::factory()->create(['id' => 900]), 'correct_fact', ['fact_id' => 900, 'statement' => 'Josh ships on Mondays.'], ActionType::MemoryCorrect, '/^Corrected fact #900: the current version is fact #\d+$/'],
    'forget_fact' => [fn () => Fact::factory()->create(['id' => 901]), 'forget_fact', ['fact_id' => 901], ActionType::MemoryForget, '/^Forget fact #901$/'],
    'save_person' => [fn () => null, 'save_person', ['name' => 'Sarah', 'relationship' => 'yarn vendor'], ActionType::PersonSave, '/^Added Sarah \(person #\d+\)$/'],
    'propose_project' => [fn () => null, 'propose_project', ['name' => 'Wool Sorter'], ActionType::ProjectPropose, '/^Proposed tracking Wool Sorter \(project #\d+\)$/'],
    'update_project' => [fn () => Project::factory()->create(['name' => 'Storyrift']), 'update_project', ['project' => 'Storyrift', 'status' => 'parked'], ActionType::ProjectUpdate, '/^Updated Storyrift \(project #\d+\): .*parked$/'],
    'update_interview' => [fn () => InterviewArea::factory()->create(['area' => 'Work']), 'update_interview', ['area' => 'Work', 'status' => 'covered'], ActionType::InterviewUpdate, '/^Interview area Work is now covered$/'],
    'propose_character_change' => [fn () => null, 'propose_character_change', ['body' => 'Drier.', 'change_summary' => 'Drier humour'], ActionType::CharacterPropose, '/^Proposed character profile version \d+$/'],
    'decide_character_change' => [fn () => CharacterProfile::factory()->proposed()->create(['proposed_in_message_id' => Message::factory()->create()->id]), 'decide_character_change', ['approve' => false], ActionType::CharacterDecide, '/^Reject character profile version \d+$/'],
    'flag_reply' => [fn () => Message::factory()->fromDonna()->create(), 'flag_reply', ['rating' => 'bad'], ActionType::ReplyFlag, '/^Flagged reply #\d+ as a bad example$/'],
    'link_repository' => [function () {
        Project::factory()->create(['name' => 'Fibermade']);
        Repository::factory()->named('fibermade-website')->create();
    }, 'link_repository', ['repository' => 'fibermade-website', 'project' => 'Fibermade'], ActionType::RepositoryLink, '/^Made fibermade-website part of Fibermade$/'],
    'create_file' => [fn () => null, 'create_file', ['name' => 'plan.md', 'content' => '# Plan'], ActionType::FileCreate, '/^Created plan\.md \(file #\d+\)$/'],
    'edit_file' => [fn () => File::factory()->markdown("# Notes\n")->create(['name' => 'notes.md']), 'edit_file', ['file' => 'notes.md', 'operation' => 'append', 'text' => 'More.'], ActionType::FileEdit, '/^notes\.md \(file #\d+\): Appended 1 line, now version 2$/'],
    'revert_file' => [fn () => app(FileWriter::class)->write(File::factory()->markdown("# Notes\n")->create(['name' => 'notes.md']), "# Changed\n", MessageAuthor::Josh, 'Edited'), 'revert_file', ['file' => 'notes.md', 'version' => 1], ActionType::FileRevert, '/^notes\.md \(file #\d+\): Reverted to version 1, now version 3$/'],
    'rename_file' => [fn () => File::factory()->markdown()->create(['name' => 'notes.md']), 'rename_file', ['file' => 'notes.md', 'name' => 'plan.md'], ActionType::FileRename, '/^Renamed notes\.md to plan\.md \(file #\d+\)$/'],
    'keep_file' => [fn () => File::factory()->markdown()->create(['name' => 'notes.md']), 'keep_file', ['file' => 'notes.md', 'keep' => true], ActionType::FileKeep, '/^Kept notes\.md \(file #\d+\)$/'],
    'link_file' => [fn () => File::factory()->markdown()->create(['name' => 'notes.md']), 'link_file', ['file' => 'notes.md', 'subjects' => [['type' => 'person', 'name' => 'Josh']]], ActionType::FileLink, '/^Linked notes\.md \(file #\d+\) to Josh/'],
    'delete_file' => [fn () => File::factory()->markdown()->create(['name' => 'notes.md']), 'delete_file', ['file' => 'notes.md'], ActionType::FileDelete, '/^Deleted notes\.md \(file #\d+\)$/'],
    'restore_file' => [fn () => File::factory()->markdown()->create(['name' => 'notes.md'])->delete(), 'restore_file', ['file' => 'notes.md'], ActionType::FileRestore, '/^Restored notes\.md \(file #\d+\)$/'],
]);

it('logs nothing for a call that was refused or changed nothing', function (Closure $given, string $tool, array $arguments) {
    donnaExists();
    fakeEmbeddings();
    $given();

    donnaCalls([[$tool, $arguments]]);

    expect(Action::count())->toBe(0);
})->with([
    'a fact that is not there' => [fn () => null, 'correct_fact', ['fact_id' => 404, 'statement' => 'Nothing.']],
    'forgetting a fact that is not there' => [fn () => null, 'forget_fact', ['fact_id' => 404]],
    'a person already saved that way' => [fn () => Person::factory()->create(['name' => 'Sarah', 'relationship' => 'yarn vendor']), 'save_person', ['name' => 'Sarah', 'relationship' => 'yarn vendor']],
    'a project she already has' => [fn () => Project::factory()->create(['name' => 'Storyrift']), 'propose_project', ['name' => 'Storyrift']],
    'a project already that way' => [fn () => Project::factory()->parked()->create(['name' => 'Storyrift']), 'update_project', ['project' => 'Storyrift', 'status' => 'parked']],
    'no proposal to decide' => [fn () => null, 'decide_character_change', ['approve' => true]],
    'no earlier reply to flag' => [fn () => null, 'flag_reply', ['rating' => 'good']],
    'an edit that matches nothing' => [fn () => File::factory()->markdown("# Notes\n")->create(['name' => 'notes.md']), 'edit_file', ['file' => 'notes.md', 'operation' => 'replace', 'find' => 'absent', 'replace' => 'x']],
    'a file that is not there' => [fn () => null, 'delete_file', ['file' => 'nothing.md']],
    'a file already kept' => [fn () => File::factory()->markdown()->kept()->create(['name' => 'notes.md']), 'keep_file', ['file' => 'notes.md', 'keep' => true]],
    'a file given the name it has' => [fn () => File::factory()->markdown()->create(['name' => 'notes.md']), 'rename_file', ['file' => 'notes.md', 'name' => 'notes.md']],
    'a repo that was in no project' => [fn () => Repository::factory()->named('donna')->create(), 'link_repository', ['repository' => 'donna', 'unlink' => true]],
]);

// phase-5.md, Action types: every tool she has is classified as changing something, or as read-only.
it('fails for a tool nobody classified', function (?array $meta) {
    donnaExists();
    githubConnected();
    fakeEmbeddings();
    $message = Message::factory()->create(['body' => 'Hello.']);

    $tools = collect((new Donna(app(ContextBuilder::class)->build($message), $message, Message::factory()->pending()->create(['meta' => $meta])))->tools())
        ->flatMap(fn (object $tool): array => $tool instanceof ToolSearch ? $tool->tools : [$tool])
        ->reject(fn (object $tool): bool => $tool instanceof ProviderTool);

    expect($tools)->not->toBeEmpty()
        ->each->toBeInstanceOf(Classified::class);
})->with([
    'an ordinary reply' => [null],
    // The eval tools are only given in eval mode.
    'a reply in eval mode' => [['eval' => true]],
]);

// A reply that fails partway is written again from the start. The Phase 3 rule for file edits, now for every action.
it('does not repeat an action when the reply it was made in is written again, and tells her what was already done', function () {
    donnaExists();
    fakeEmbeddings();
    Queue::fake([EmbedMessage::class, TagTopics::class]);
    $reply = pendingReplyTo('Sarah is my yarn vendor, and remember I ship on Fridays.');
    $calls = [
        new ToolCall('call_1', 'save_person', ['name' => 'Sarah', 'relationship' => 'yarn vendor']),
        new ToolCall('call_2', 'remember', ['statement' => 'Josh ships on Fridays.']),
    ];

    // The first attempt dies after both changes; the queue would run the job again.
    Donna::fake([...$calls, '']);
    expect(fn () => app()->call([new GenerateReply($reply), 'handle']))->toThrow(RuntimeException::class, 'empty reply');

    Donna::fake([...$calls, 'Done.']);
    GenerateReply::dispatchSync($reply->refresh());

    expect(Action::pluck('type')->all())->toBe([ActionType::PersonSave, ActionType::MemoryRemember])
        ->and(Person::where('name', 'Sarah')->count())->toBe(1)
        ->and(Fact::where('statement', 'Josh ships on Fridays.')->count())->toBe(1);

    Donna::assertPrompted(fn ($prompt): bool => $prompt->contains('An earlier attempt at this reply was cut short')
        && $prompt->contains('Added Sarah (person #')
        && $prompt->contains('Remembered fact #'));
});

it('never deletes from the log', function () {
    expect(fn () => Action::factory()->approved()->create()->delete())->toThrow(LogicException::class)
        ->and(Action::count())->toBe(1);
});
