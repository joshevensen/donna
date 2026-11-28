<?php

use App\Integrations\GitHub\Jobs\SyncRepository;
use App\Integrations\GitHub\RepositorySync;
use App\Jobs\EmbedMessage;
use App\Jobs\TagTopics;
use App\Models\Integration;
use App\Models\Project;
use App\Models\Repository;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\travelTo;

beforeEach(function () {
    Queue::fake([EmbedMessage::class, TagTopics::class]);
    donnaExists();
    fakeEmbeddings();
    config(['donna.context.recent_messages' => 0]);
});

// Story: when a repo isn't part of any project, Donna proposes one for it, once.
it('tells her which recently pushed repos are in no project, until a project is proposed for one', function () {
    Integration::factory()->create();
    Repository::factory()->named('fibermade-website')->create(['pushed_at' => now()->subDays(3)]);
    Repository::factory()->named('pattern-parser', 'ptrnformat')->create(['pushed_at' => now()->subDays(80)]);
    Repository::factory()->named('dotfiles')->create(['pushed_at' => now()->subDays(200)]);
    Repository::factory()->named('old-experiments')->archived()->create(['pushed_at' => now()->subDay()]);
    Repository::factory()->named('donna')->create(['project_id' => Project::factory()->create(['name' => 'Donna'])->id]);

    [, $context] = answerTo('Morning.');

    expect($context->prompt)->toContain('Repos not in a project: fibermade-website, ptrnformat/pattern-parser.');

    donnaCalls([['propose_project', ['name' => 'Fibermade Website', 'repositories' => ['fibermade-website']]]]);

    [, $context] = answerTo('Anything else?');

    expect($context->prompt)->toContain('Repos not in a project: ptrnformat/pattern-parser.')
        // The proposal itself is still waiting on him.
        ->toContain('Project you suggested tracking')
        ->toContain('Fibermade Website');
});

// Story: "is GitHub syncing?" gets a true answer.
it('tells her when the sync is failing and since when, and nothing once it is healthy', function () {
    travelTo('2026-11-28 18:00:00');
    $integration = Integration::factory()->create();

    [, $healthy] = answerTo('Is GitHub syncing?');

    $integration->markFailing('repository:1', 'Syncing joshevensen/donna failed: GitHub answered 502');

    [, $failing] = answerTo('Is GitHub syncing?');

    expect($healthy->prompt)->not->toContain('GitHub sync has been failing')
        ->and($failing->prompt)->toContain('The GitHub sync has been failing since Sat Nov 28, 2026 12:00 PM, so what you know about the repos may be out of date. The error: Syncing joshevensen/donna failed: GitHub answered 502');
});

// Invariant: credentials never appear in messages, costs, traces, logs or prompts.
it('keeps the App\'s secrets out of prompts, model output, errors and the cache', function () {
    $integration = githubConnected();
    $key = $integration->credential('private_key');
    fakeGitHub()->respond('/repos/joshevensen/donna/milestones', ['message' => 'Server Error'], 500);
    $repository = Repository::factory()->named('donna')->create();

    // A sync that fails with the token in play, and the reason kept for Donna.
    $failure = rescue(fn () => app(RepositorySync::class)->sync($repository), fn (Throwable $exception) => $exception, report: false);
    (new SyncRepository($repository->id))->failed($failure);

    [, $context] = answerTo('Is GitHub syncing?');

    $secrets = ['ghs_installation_token', 'webhook-secret', trim(explode("\n", $key)[1])];

    $seen = implode("\n", [
        $context->character, $context->profile, $context->prompt,
        $failure->getMessage(),
        $integration->refresh()->last_error,
        $integration->load('credentials')->toJson(),
        // The token is cached, encrypted: the stored value is not the token.
        (string) Cache::get('github:installation-token:1001'),
        json_encode(DB::table('credentials')->pluck('value')),
    ]);

    expect($failure)->toBeInstanceOf(RequestException::class)
        ->and($seen)->toContain('GitHub sync has been failing')
        ->and(collect($secrets)->filter(fn (string $secret): bool => str_contains($seen, $secret))->all())->toBe([]);
});
