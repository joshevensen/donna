<?php

use App\Enums\CostPurpose;
use App\Enums\ExtractionRunStatus;
use App\Models\Cost;
use App\Models\ExtractionRun;
use App\Models\Fact;
use App\Models\Trace;
use App\Models\User;

use function Pest\Laravel\travelTo;

/*
 | The diagnostics API, extraction runs (task 4): what the daily extraction
 | was asked, what it decided, and what that cost.
 */

beforeEach(function () {
    donnaExists();
    $this->withToken(User::first()->createToken('diagnostics', ['diagnostics'])->plainTextToken);
});

/**
 * A cost charged to an extraction run.
 */
function extractionCost(ExtractionRun $run, string $usd): Cost
{
    return Cost::factory()->create(['purpose' => CostPurpose::Extraction, 'trigger_type' => 'extraction_run', 'trigger_id' => $run->id, 'usd' => $usd]);
}

// AC-4: the runs, newest first, each with its status, window and cost.
it('lists extraction runs newest first with what each cost', function () {
    travelTo('2026-11-24 09:00:00');
    $older = ExtractionRun::factory()->applied()->create();
    extractionCost($older, '0.100000');
    extractionCost($older, '0.050000');
    travelTo('2026-11-25 09:00:00');
    $newer = ExtractionRun::factory()->create(['status' => ExtractionRunStatus::Failed, 'error' => 'The batch expired.']);

    $runs = $this->getJson('/api/v1/diagnostics/extraction-runs')->assertOk()->json('data');

    expect(collect($runs)->pluck('id')->all())->toBe([$newer->id, $older->id])
        ->and($runs[0])->toMatchArray(['status' => 'failed', 'error' => 'The batch expired.'])
        ->and((float) $runs[0]['cost_usd'])->toEqual(0.0)
        ->and((float) $runs[1]['cost_usd'])->toEqualWithDelta(0.15, 0.000001);
});

// AC-4: one run shows each request it made and what the model decided, from its traces, and only its own.
it('shows what a run asked and decided, how many facts it wrote, and what it cost', function () {
    travelTo('2026-11-25 09:00:00');
    $run = ExtractionRun::factory()->applied()->create();
    $decided = ['facts' => [['statement' => 'Kristen wants to do the Houston show.', 'reason' => 'Stated plainly by Josh.']]];
    Trace::factory()->create([
        'purpose' => CostPurpose::Extraction, 'trigger_type' => 'extraction_run', 'trigger_id' => $run->id,
        'invocation_id' => 'day-2026-11-24', 'model' => 'claude-sonnet-5-5',
        'request' => ['messages' => [['role' => 'user', 'content' => 'Kristen wants to do the Houston show.']]],
        'response' => ['output' => $decided], 'duration_ms' => 1200,
    ]);
    Trace::factory()->create(['purpose' => CostPurpose::Extraction, 'trigger_type' => 'extraction_run', 'trigger_id' => ExtractionRun::factory()->create()->id, 'invocation_id' => 'day-2026-11-20']);
    extractionCost($run, '0.250000');
    Fact::factory()->count(2)->create();
    travelTo('2026-11-25 09:00:30');
    Fact::factory()->create();
    travelTo('2026-11-25 12:00:00');
    Fact::factory()->create();

    $shown = $this->getJson("/api/v1/diagnostics/extraction-runs/{$run->id}")->assertOk()->json('data');

    expect($shown)->toMatchArray(['id' => $run->id, 'status' => 'applied', 'facts_created' => 3])
        ->and($shown['requests'])->toHaveCount(1)
        ->and($shown['requests'][0])->toMatchArray([
            'invocation_id' => 'day-2026-11-24',
            'model' => 'claude-sonnet-5-5',
            'response' => ['output' => $decided],
            'duration_ms' => 1200,
        ])
        ->and($shown['requests'][0]['request']['messages'][0]['content'])->toBe('Kristen wants to do the Houston show.')
        ->and((float) $shown['cost_usd'])->toEqualWithDelta(0.25, 0.000001);
});

// AC-4: a run whose results were never applied wrote no facts.
it('counts no facts for a run whose results were never applied', function () {
    $run = ExtractionRun::factory()->create();
    Fact::factory()->create();

    $this->getJson("/api/v1/diagnostics/extraction-runs/{$run->id}")
        ->assertOk()
        ->assertJsonPath('data.facts_created', 0);
});
