<?php

use App\Catalog\Jobs\ProposeSwitches;
use App\Enums\ActionStatus;
use App\Enums\ActionTier;
use App\Enums\ActionType;
use App\Enums\AiModelStatus;
use App\Enums\Capability;
use App\Enums\EvalKind;
use App\Evals\Events\EvalRunFinished;
use App\Models\Action;
use App\Models\AiModel;
use App\Models\EvalCase;
use App\Models\EvalResult;
use App\Models\EvalRun;
use App\Models\Message;

/**
 * Give a model a tagging score, as a finished run would have left it.
 */
function scoreTagging(AiModel $model, float $score, string $costPerCase, int $daysAgo = 1): void
{
    $model->capabilities()->updateOrCreate(['capability' => Capability::Tagging], [
        'fit' => 'approved',
        'score' => $score,
        'cost_per_case_usd' => $costPerCase,
        'eval_run_id' => EvalRun::factory()->create()->id,
        'scored_at' => now()->subDays($daysAgo),
    ]);
}

function taggingSwitch(): ?Action
{
    return Action::query()->where('type', ActionType::ModelSet)->where('payload->capability', 'tagging')->first();
}

// Story 8: the rule, in code, over the numbers on the card. Haiku 5.5 does tagging today; margin 0.05, floor 0.5.
it('proposes a switch only where the rule says so', function (float $current, AiModelStatus $currentStatus, float $score, string $cost, int $daysAgo, AiModelStatus $status, bool $proposed): void {
    donnaExists();
    $haiku = AiModel::query()->where('model_id', 'claude-haiku-5-5')->sole();
    $haiku->update(['status' => $currentStatus]);
    scoreTagging($haiku, $current, '0.010000');
    $candidate = AiModel::factory()->create(['status' => $status]);
    scoreTagging($candidate, $score, $cost, $daysAgo);

    ProposeSwitches::dispatchSync(EvalRun::factory()->create());

    expect(taggingSwitch()?->payload['ai_model_id'])->toBe($proposed ? $candidate->id : null);
})->with([
    'within the margin and cheaper' => [0.80, AiModelStatus::Active, 0.77, '0.005000', 1, AiModelStatus::Active, true],
    'within the margin but dearer' => [0.80, AiModelStatus::Active, 0.82, '0.020000', 1, AiModelStatus::Active, false],
    'cheaper but beyond the margin' => [0.80, AiModelStatus::Active, 0.70, '0.005000', 1, AiModelStatus::Active, false],
    'cheaper but below the floor' => [0.52, AiModelStatus::Active, 0.48, '0.005000', 1, AiModelStatus::Active, false],
    'a score older than four weeks' => [0.80, AiModelStatus::Active, 0.79, '0.005000', 40, AiModelStatus::Active, false],
    'a deprecated candidate' => [0.80, AiModelStatus::Active, 0.79, '0.005000', 1, AiModelStatus::Deprecated, false],
    'current below the floor: the one that clears it, though dearer' => [0.40, AiModelStatus::Active, 0.60, '0.020000', 1, AiModelStatus::Active, true],
    'current below the floor, nothing clears it' => [0.40, AiModelStatus::Active, 0.45, '0.005000', 1, AiModelStatus::Active, false],
    'current deprecated: the one that clears the floor, though dearer and lower' => [0.90, AiModelStatus::Deprecated, 0.60, '0.020000', 1, AiModelStatus::Active, true],
]);

// Story 8: a finished run's scores reach the catalog, the cheapest qualifying model is proposed under the report,
// and nothing changes until Josh taps it; a decline isn't repeated until a newer run changes the scores.
it('copies a run\'s scores, proposes the cheapest switch under its report, and waits for the tap', function (): void {
    donnaExists();
    $haiku = AiModel::query()->where('model_id', 'claude-haiku-5-5')->sole();
    $cheap = AiModel::factory()->approvedFor(Capability::Tagging)->create();
    $cheaper = AiModel::factory()->approvedFor(Capability::Tagging)->create();
    $cases = EvalCase::factory()->tagging()->count(2)->create();

    $finish = function (array $scores) use ($cases): EvalRun {
        $run = EvalRun::factory()->create([
            'models' => [EvalKind::Tagging->value => array_keys($scores)],
            'report_message_id' => Message::factory()->fromDonna()->create()->id,
        ]);

        foreach ($scores as $model => [$score, $usd]) {
            foreach ($cases as $case) {
                EvalResult::factory()->for($run, 'run')->for($case, 'case')->scored($score)->create(['model' => $model, 'usd' => $usd]);
            }
        }

        EvalRunFinished::dispatch($run);

        return $run;
    };

    $run = $finish(['claude-haiku-5-5' => [0.80, '0.010'], $cheap->model_id => [0.79, '0.006'], $cheaper->model_id => [0.78, '0.004']]);
    $proposal = taggingSwitch();

    expect($haiku->capability(Capability::Tagging)->fresh())
        ->score->toBe(0.8)
        ->cost_per_case_usd->toBe('0.010000')
        ->eval_run_id->toBe($run->id)
        ->and($proposal)
        ->status->toBe(ActionStatus::Pending)
        ->tier->toBe(ActionTier::Permanent)
        ->message_id->toBe($run->report_message_id)
        ->and($proposal->payload['ai_model_id'])->toBe($cheaper->id)
        ->and($proposal->type->canBeOffered())->toBeFalse()
        ->and(Capability::Tagging->model()->id)->toBe($haiku->id);

    joshTaps($proposal, 'decline')->assertOk();
    $finish(['claude-haiku-5-5' => [0.80, '0.010'], $cheaper->model_id => [0.78, '0.004']]);

    expect(Action::query()->where('type', ActionType::ModelSet)->count())->toBe(1);

    $finish(['claude-haiku-5-5' => [0.80, '0.010'], $cheaper->model_id => [0.79, '0.004']]);
    $again = Action::query()->where('type', ActionType::ModelSet)->latest('id')->first();

    expect($again)->not->toBe(null)->status->toBe(ActionStatus::Pending)
        ->and($again->id)->not->toBe($proposal->id);

    joshTaps($again)->assertOk();

    expect(Capability::Tagging->model()->id)->toBe($cheaper->id);
});
