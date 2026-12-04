<?php

use App\Enums\CodeTaskNoteKind;
use App\Jobs\FireCodeRuns;
use App\Models\CodeTask;
use App\Models\CodeTaskNote;
use App\Models\Integration;
use App\Models\Repository;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\travel;

/*
 | How a run starts (phase-6.md): Donna fires the scheduled task only when
 | the queue has a task for a run, and only while fewer runs are going
 | than configured. Her scheduler fires again for what nothing claimed.
 */

beforeEach(function () {
    donnaExists();
    fakeEmbeddings();
    githubConnected();
});

it('fires a run only for a task one could take now, and never more than the runs allowed', function (Closure $given, array $hinted) {
    $fires = claudeCodeFires();
    $tasks = $given();

    FireCodeRuns::dispatchSync();

    expect($fires->map(fn (Request $request): string => $request['text'])->all())->toBe(array_map(fn (string $title): string => (string) $tasks[$title]->id, $hinted));

    foreach ($hinted as $title) {
        expect($tasks[$title]->refresh())->fired_at->not->toBeNull()->fires->toBe(1);
    }
})->with([
    'a ready task' => [fn () => ['A' => CodeTask::factory()->ready()->create()], ['A']],
    'nothing eligible' => [fn () => ['A' => CodeTask::factory()->draft()->create()], []],
    'one per repository' => [function () {
        $repository = Repository::factory()->create(['project_id' => CodeTask::factory()->create()->project_id]);

        return ['A' => CodeTask::factory()->in($repository)->ready()->create(['position' => 1]), 'B' => CodeTask::factory()->in($repository)->ready()->create(['position' => 2])];
    }, ['A']],
    'a fire nothing has claimed yet counts as a run going' => [function () {
        config(['donna.code.runs' => 2]);
        CodeTask::factory()->building()->create();
        CodeTask::factory()->ready()->create(['fired_at' => now()->subMinutes(5), 'fires' => 1, 'position' => 1]);

        return ['C' => CodeTask::factory()->ready()->create(['position' => 2])];
    }, []],
]);

it('sends the hint as untrusted text with the scheduled task\'s token', function () {
    $fires = claudeCodeFires();
    $task = CodeTask::factory()->draft()->create();

    donnaCalls([['code_task_ready', ['task' => $task->id]]], said: 'Ready.');

    expect($fires)->toHaveCount(1)
        ->and($fires->first())
        ->url()->toBe('https://api.anthropic.com/v1/claude_code/routines/trig_01abc/fire')
        ->header('Authorization')->toBe(['Bearer sk-ant-oat01-fire-token'])
        ->header('anthropic-beta')->toBe([config('donna.code.claude_code.beta')])
        ->data()->toBe(['text' => (string) $task->id]);
});

it('fires again for a task nothing claimed, backs off to hourly after three, and tells Josh once', function () {
    $fires = claudeCodeFires();
    CodeTask::factory()->ready()->create();

    $fireAfter = function (int $minutes) use ($fires): int {
        travel($minutes)->minutes();
        FireCodeRuns::dispatchSync();

        return $fires->count();
    };

    expect($fireAfter(0))->toBe(1)
        ->and($fireAfter(10))->toBe(1)
        ->and($fireAfter(6))->toBe(2)
        ->and($fireAfter(16))->toBe(3)
        ->and($fireAfter(16))->toBe(3)
        ->and($fireAfter(16))->toBe(3)
        ->and($fireAfter(30))->toBe(4)
        ->and(CodeTaskNote::query()->where('kind', CodeTaskNoteKind::RunsNotStarting)->count())->toBe(1);
});

it('keeps a refused fire\'s reason for --status, and fires nothing more that round', function () {
    $fires = claudeCodeFires(401);
    CodeTask::factory()->ready()->create(['position' => 1]);
    CodeTask::factory()->ready()->create(['position' => 2]);

    FireCodeRuns::dispatchSync();

    expect($fires)->toHaveCount(1)
        ->and(Integration::claudeCode()->last_error)->toContain('401');

    $this->artisan('donna:claude-code', ['--status' => true])->expectsOutputToContain('401')->assertSuccessful();
});

it('stores the fire URL and token encrypted, and fires nothing to test them', function () {
    Http::preventStrayRequests();

    $this->artisan('donna:claude-code')
        ->expectsQuestion('Fire URL', 'https://api.anthropic.com/v1/claude_code/routines/trig_01xyz/fire')
        ->expectsQuestion('Token', 'sk-ant-oat01-secret')
        ->assertSuccessful();

    $integration = Integration::claudeCode();

    expect($integration->credential('fire_token'))->toBe('sk-ant-oat01-secret')
        ->and(DB::table('credentials')->where('name', 'fire_token')->value('value'))->not->toContain('sk-ant-oat01-secret');
});
