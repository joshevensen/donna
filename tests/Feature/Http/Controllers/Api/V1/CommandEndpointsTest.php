<?php

use App\Ai\Agents\Donna;
use App\Ai\Agents\TopicTagger;
use App\Enums\AiModelStatus;
use App\Enums\Capability;
use App\Enums\CodeTaskStatus;
use App\Enums\CostPurpose;
use App\Enums\ProjectStatus;
use App\Enums\ProjectTier;
use App\Models\AiModel;
use App\Models\CodeTask;
use App\Models\Cost;
use App\Models\Person;
use App\Models\Project;
use App\Models\Repository;
use App\Models\User;
use Carbon\CarbonImmutable;
use Laravel\Ai\Embeddings;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\travelTo;

/*
 | /projects, /people and /cost in the web app answer from these. They are
 | queries: no model call, no `costs` row (code before LLM).
 */

it('returns 401 without a session', function (string $uri) {
    getJson($uri)->assertUnauthorized();
})->with([
    'projects' => '/api/v1/projects',
    'people' => '/api/v1/people',
    'costs' => '/api/v1/costs',
    'models' => '/api/v1/models',
]);

// Task 38, AC-10 and AC-11: each project card carries its summary and its counts of tasks and drafts.
it('lists the projects that are not dropped, by name, with the owner only when it is not Josh, its summary and its counts of tasks and drafts', function () {
    actingAs(User::factory()->create());
    $josh = Person::factory()->josh()->create();
    $kristen = Person::factory()->create(['name' => 'Kristen', 'relationship' => 'wife']);

    $storyrift = Project::factory()->parked()->create(['name' => 'Storyrift', 'tier' => ProjectTier::Fun, 'owner_person_id' => $josh->id]);
    $garage = Project::factory()->proposed()->create(['name' => 'Garage gym', 'owner_person_id' => $kristen->id]);
    $fibermade = Project::factory()->create(['name' => 'fibermade', 'tier' => ProjectTier::Main, 'status' => ProjectStatus::Active, 'summary' => 'The marketplace for indie dyers. Six dyers live by launch.']);
    $kitchen = Project::factory()->create(['name' => 'Kitchen remodel', 'tier' => ProjectTier::Secondary, 'owner_person_id' => $kristen->id]);
    Project::factory()->dropped()->create(['name' => 'Abandoned app']);

    // Fibermade's queue: what is in flight counts as a task, drafts and ideas as drafts, finished work as neither.
    $app = Repository::factory()->named('fibermade-app')->create(['project_id' => $fibermade->id]);

    foreach (['ready', 'building', 'blocked', 'review', 'revise', 'draft', 'idea', 'done', 'dropped'] as $status) {
        CodeTask::factory()->in($app)->create(['status' => CodeTaskStatus::from($status)]);
    }

    // A project with no repo has no line: its code fields are empty.
    $noCode = ['repositories' => [], 'open_issues' => 0, 'open_issues_with_pr' => 0, 'pull_requests' => []];
    $nothingQueued = ['task_count' => 0, 'draft_count' => 0];

    getJson('/api/v1/projects')
        ->assertOk()
        ->assertExactJson([
            'data' => [
                [
                    'id' => $fibermade->id, 'name' => 'fibermade', 'tier' => 'main', 'status' => 'active', 'owner' => null,
                    'summary' => 'The marketplace for indie dyers. Six dyers live by launch.',
                    'repositories' => [['id' => $app->id, 'name' => 'fibermade-app']], 'open_issues' => 0, 'open_issues_with_pr' => 0, 'pull_requests' => [],
                    'task_count' => 5, 'draft_count' => 2,
                ],
                ['id' => $garage->id, 'name' => 'Garage gym', 'tier' => null, 'status' => 'proposed', 'owner' => 'Kristen', 'summary' => null, ...$noCode, ...$nothingQueued],
                ['id' => $kitchen->id, 'name' => 'Kitchen remodel', 'tier' => 'secondary', 'status' => 'active', 'owner' => 'Kristen', 'summary' => null, ...$noCode, ...$nothingQueued],
                ['id' => $storyrift->id, 'name' => 'Storyrift', 'tier' => 'fun', 'status' => 'parked', 'owner' => null, 'summary' => null, ...$noCode, ...$nothingQueued],
            ],
            'meta' => ['unlinked_repositories' => 0],
        ]);
});

it('lists the people Donna knows, by name, leaving out Josh and Donna herself', function () {
    actingAs(User::factory()->create());
    Person::factory()->josh()->create();
    Person::factory()->donna()->create();
    $sam = Person::factory()->create(['name' => 'sam', 'relationship' => null]);
    $kristen = Person::factory()->create(['name' => 'Kristen', 'relationship' => 'wife']);
    $alex = Person::factory()->create(['name' => 'Alex', 'relationship' => 'friend']);

    getJson('/api/v1/people')
        ->assertOk()
        ->assertExactJson(['data' => [
            ['id' => $alex->id, 'name' => 'Alex', 'relationship' => 'friend'],
            ['id' => $kristen->id, 'name' => 'Kristen', 'relationship' => 'wife'],
            ['id' => $sam->id, 'name' => 'sam', 'relationship' => null],
        ]]);
});

// The periods themselves are CostReport's (tests/Feature/Ai/Tools/CostReportTest.php); this is the endpoint's shape.
it('reports spend today and this month, by purpose', function () {
    actingAs(User::factory()->create());
    // 9am on Nov 26 in Chicago.
    travelTo('2026-11-26 15:00:00');
    Cost::factory()->create(['purpose' => CostPurpose::Reply, 'usd' => '1.250000', 'created_at' => '2026-11-26 12:00:00']);
    Cost::factory()->create(['purpose' => CostPurpose::Embedding, 'usd' => '0.010000', 'created_at' => '2026-11-26 14:00:00']);
    Cost::factory()->create(['purpose' => CostPurpose::Extraction, 'usd' => '0.250000', 'created_at' => '2026-11-10 12:00:00']);

    getJson('/api/v1/costs')
        ->assertOk()
        ->assertExactJson(['data' => [
            'today' => [
                'period' => 'today',
                'from' => '2026-11-26',
                'until' => '2026-11-26',
                'total_usd' => '1.26',
                'calls' => 2,
                'web_searches' => 0,
                'by_purpose' => [
                    'embedding' => ['usd' => '0.01', 'calls' => 1],
                    'reply' => ['usd' => '1.25', 'calls' => 1],
                ],
                'code_runs' => 0,
                'code_run_minutes' => 0,
            ],
            'this_month' => [
                'period' => 'this_month',
                'from' => '2026-11-01',
                'until' => '2026-11-30',
                'total_usd' => '1.51',
                'calls' => 3,
                'web_searches' => 0,
                'by_purpose' => [
                    'embedding' => ['usd' => '0.01', 'calls' => 1],
                    'extraction' => ['usd' => '0.25', 'calls' => 1],
                    'reply' => ['usd' => '1.25', 'calls' => 1],
                ],
                'code_runs' => 0,
                'code_run_minutes' => 0,
            ],
            // $1.51 over 26 days, for 30 days.
            'projected_usd' => '1.74',
        ]]);
});

/*
 | Task 38, AC-8: the header's projected month-end figure. Month to date,
 | divided by the days elapsed (today counts), times the days in the month,
 | all by Josh's calendar. Each cost is placed by Josh's clock and stored in UTC.
 */
it('projects the month-end spend from month to date in Josh\'s timezone', function (string $now, array $costs, string $projected) {
    actingAs(User::factory()->create());
    $zone = config('donna.timezone');
    travelTo(CarbonImmutable::parse($now, $zone));

    foreach ($costs as $at => $usd) {
        Cost::factory()->create(['usd' => $usd, 'created_at' => CarbonImmutable::parse($at, $zone)->utc()]);
    }

    getJson('/api/v1/costs')
        ->assertOk()
        ->assertJsonPath('data.projected_usd', $projected);
})->with([
    // $4.51 over 14 of November's 30 days: 451 × 30 ÷ 14 = 966.4 cents. October's spend doesn't count.
    'mid-month' => ['2026-11-14 15:00', ['2026-10-31 12:00' => '9.000000', '2026-11-02 09:00' => '3.000000', '2026-11-14 08:00' => '1.510000'], '9.66'],
    // Day 1 counts as one day elapsed: $0.42 × 31. 11:30pm on Nov 30 is already Dec 1 in UTC, but still November's.
    'the first day of a month' => ['2026-12-01 09:00', ['2026-11-30 23:30' => '5.000000', '2026-12-01 00:30' => '0.420000'], '13.02'],
    // February 2027 has 28 days: $2.00 over 10 days, × 28.
    'a short month' => ['2027-02-10 12:00', ['2027-02-03 12:00' => '0.750000', '2027-02-10 07:00' => '1.250000'], '5.60'],
    // The last evening of November is already December in UTC: still 30 of 30 days, so the projection is the month to date.
    'the last evening of a month' => ['2026-11-30 22:00', ['2026-11-04 12:00' => '7.250000'], '7.25'],
    // 5 cents over 2 of December's 31 days is 77.5 cents, rounded half up.
    'half a cent' => ['2026-12-02 12:00', ['2026-12-01 12:00' => '0.050000'], '0.78'],
    'an empty month' => ['2026-11-14 15:00', ['2026-10-20 12:00' => '3.000000'], '0.00'],
]);

// phase-6.3.md, story 5: each model with its status and price, and per capability its latest score and whether it is in use.
it('lists the model catalog with what each capability uses', function () {
    actingAs(User::factory()->create());
    $haiku = AiModel::query()->where('model_id', 'claude-haiku-5-5')->sole();
    $haiku->capabilities()->where('capability', Capability::Tagging)->update(['score' => 0.93, 'cost_per_case_usd' => '0.001200', 'scored_at' => '2026-12-03 18:00:00']);
    AiModel::factory()->proposed()->create(['model_id' => 'claude-haiku-6', 'display_name' => 'Claude Haiku 6', 'status' => AiModelStatus::Deprecated, 'retires_at' => '2027-03-01 12:00:00']);

    $response = getJson('/api/v1/models')->assertOk();

    expect($response->json('data.settings'))->toBe([
        ['capability' => 'reply', 'model_id' => 'claude-sonnet-5-5', 'display_name' => 'Claude Sonnet 5.5', 'margin' => 0.05, 'floor' => 0.5],
        ['capability' => 'tagging', 'model_id' => 'claude-haiku-5-5', 'display_name' => 'Claude Haiku 5.5', 'margin' => 0.05, 'floor' => 0.5],
        ['capability' => 'extraction', 'model_id' => 'claude-sonnet-5-5', 'display_name' => 'Claude Sonnet 5.5', 'margin' => 0.05, 'floor' => 0.5],
    ])
        ->and(collect($response->json('data.models'))->pluck('model_id')->all())->toBe(['claude-haiku-5-5', 'claude-sonnet-5', 'claude-sonnet-5-5', 'claude-opus-5-5', 'claude-haiku-6'])
        ->and($response->json('data.models.0'))->toMatchArray([
            'status' => 'active',
            'retires_on' => null,
            'price' => ['input' => '0.100000', 'output' => '0.500000', 'cache_write' => '0.125000', 'cache_write_1h' => '0.200000', 'cache_read' => '0.010000'],
        ])
        ->and($response->json('data.models.0.capabilities.tagging'))->toBe(['fit' => 'approved', 'score' => 0.93, 'cost_per_case_usd' => '0.001200', 'scored_on' => '2026-12-03', 'in_use' => true])
        ->and($response->json('data.models.0.capabilities.reply.in_use'))->toBeFalse()
        ->and($response->json('data.models.4'))->toMatchArray(['status' => 'deprecated', 'retires_on' => '2027-03-01', 'price' => null])
        ->and($response->json('data.models.4.capabilities.reply'))->toBe(['fit' => null, 'score' => null, 'cost_per_case_usd' => null, 'scored_on' => null, 'in_use' => false]);
});

it('answers without calling a model or recording a cost', function (string $uri) {
    actingAs(User::factory()->create());
    Person::factory()->josh()->create();
    Person::factory()->donna()->create();
    Person::factory()->create(['name' => 'Kristen']);
    Project::factory()->create(['name' => 'Fibermade']);
    Cost::factory()->create();

    Donna::fake()->preventStrayPrompts();
    TopicTagger::fake()->preventStrayPrompts();
    Embeddings::fake()->preventStrayEmbeddings();

    getJson($uri)->assertOk();

    Donna::assertNeverPrompted();
    TopicTagger::assertNeverPrompted();
    Embeddings::assertNothingGenerated();
    expect(Cost::count())->toBe(1);
})->with([
    'projects' => '/api/v1/projects',
    'people' => '/api/v1/people',
    'costs' => '/api/v1/costs',
    'models' => '/api/v1/models',
]);
