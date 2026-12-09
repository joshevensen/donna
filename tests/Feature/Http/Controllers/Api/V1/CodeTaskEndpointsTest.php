<?php

use App\Enums\CodeTaskFileKind;
use App\Enums\FileKind;
use App\Models\CodeTask;
use App\Models\File;
use App\Models\PullRequest;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

// Story: /tasks links a task's pull request to GitHub (task 6, AC-4).
it('gives a task its pull request with the full GitHub URL, and none when it has no pull request', function () {
    actingAs(User::factory()->create());
    $pullRequest = PullRequest::factory()->create(['number' => 25]);
    $withPullRequest = CodeTask::factory()->ready()->create(['pull_request_id' => $pullRequest->id]);
    $without = CodeTask::factory()->ready()->create();

    $tasks = collect(getJson('/api/v1/code-tasks')->assertOk()->json('data'))->keyBy('id');

    expect($tasks[$withPullRequest->id]['pull_request'])->toMatchArray(['number' => 25, 'url' => $pullRequest->url])
        ->and($tasks[$without->id]['pull_request'])->toBeNull();
});

// Task 38, AC-12: a row in the Tasks or Drafts list opens a read-only task view that shows the spec.
it('gives one task the markdown of its spec, and null when it has no spec yet or the spec was deleted', function () {
    actingAs(User::factory()->create());
    $specced = CodeTask::factory()->specced("## Goal\n\nPersistent lists beside the chat.\n")->create();
    $idea = CodeTask::factory()->create();
    $deleted = CodeTask::factory()->specced('Josh asked for this to be deleted.')->create();
    $deleted->specFile->delete();

    getJson("/api/v1/code-tasks/{$specced->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $specced->id)
        ->assertJsonPath('data.spec', "## Goal\n\nPersistent lists beside the chat.\n");

    getJson("/api/v1/code-tasks/{$idea->id}")
        ->assertOk()
        ->assertJsonPath('data.spec', null);

    // A deleted file is gone everywhere else in the app, so its text isn't shown here either.
    getJson("/api/v1/code-tasks/{$deleted->id}")
        ->assertOk()
        ->assertJsonPath('data.spec', null);
});

// Task 44, AC-7, AC-8: the task view shows what was sent to the task, in the order it came, and never a deleted file.
it('gives one task its attachments in the order they were sent, leaving out deleted files, and none on the list', function () {
    actingAs(User::factory()->create());
    $task = CodeTask::factory()->draft()->create();
    // Made first and attached last: the order is the order they were sent, not the files' own.
    $result = File::factory()->image()->create(['name' => 'built.png']);
    $page = File::factory()->markdown('<!doctype html><p>Home</p>')->create(['name' => 'home.html', 'kind' => FileKind::Html, 'mime' => 'text/html']);
    $screenshot = File::factory()->image()->create(['name' => 'home-empty.png']);
    $deleted = File::factory()->image()->create(['name' => 'old-home.png']);
    $note = File::factory()->markdown('Added an empty state.')->create(['name' => 'note.md']);

    foreach ([[$page, 'mockup'], [$screenshot, 'screenshot'], [$deleted, 'screenshot'], [$note, 'note'], [$result, 'result']] as [$file, $kind]) {
        $task->files()->create(['file_id' => $file->id, 'kind' => CodeTaskFileKind::from($kind)]);
    }
    $deleted->delete();

    getJson("/api/v1/code-tasks/{$task->id}")
        ->assertOk()
        ->assertJsonPath('data.spec', "## Goal\n\nShip it.\n\n## Acceptance criteria\n\n- AC-1: it works.\n")
        ->assertJsonPath('data.attachments', [
            ['id' => $page->id, 'name' => 'home.html', 'kind' => 'html', 'attached_as' => 'mockup'],
            ['id' => $screenshot->id, 'name' => 'home-empty.png', 'kind' => 'image', 'attached_as' => 'screenshot'],
            ['id' => $note->id, 'name' => 'note.md', 'kind' => 'markdown', 'attached_as' => 'note'],
            ['id' => $result->id, 'name' => 'built.png', 'kind' => 'image', 'attached_as' => 'result'],
        ]);

    expect(collect(getJson('/api/v1/code-tasks')->assertOk()->json('data'))->firstWhere('id', $task->id))->not->toHaveKey('attachments');
});

// Task 44, AC-7, AC-8: no attachments is an empty list, and a deleted spec doesn't take the attachments down with it.
it('gives a task with no attachments an empty list, and still shows the attachments when its spec was deleted', function () {
    actingAs(User::factory()->create());
    $none = CodeTask::factory()->draft()->create();
    $specDeleted = CodeTask::factory()->draft()->create();
    $screenshot = File::factory()->image()->create(['name' => 'home-empty.png']);
    $specDeleted->files()->create(['file_id' => $screenshot->id, 'kind' => CodeTaskFileKind::Screenshot]);
    $specDeleted->specFile->delete();

    getJson("/api/v1/code-tasks/{$none->id}")->assertOk()->assertJsonPath('data.attachments', []);

    getJson("/api/v1/code-tasks/{$specDeleted->id}")
        ->assertOk()
        ->assertJsonPath('data.spec', null)
        ->assertJsonPath('data.attachments', [
            ['id' => $screenshot->id, 'name' => 'home-empty.png', 'kind' => 'image', 'attached_as' => 'screenshot'],
        ]);
});
