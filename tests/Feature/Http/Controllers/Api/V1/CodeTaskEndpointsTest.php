<?php

use App\Models\CodeTask;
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
