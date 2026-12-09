<?php

use App\Catalog\Jobs\ProposeCapabilities;
use App\Enums\ActionStatus;
use App\Enums\ActionTier;
use App\Enums\ActionType;
use App\Enums\AiModelStatus;
use App\Enums\Capability;
use App\Enums\CapabilityFit;
use App\Enums\CodeTaskNoteKind;
use App\Enums\CostPurpose;
use App\Models\Action;
use App\Models\AiModel;
use App\Models\CodeTaskNote;
use App\Models\Cost;
use App\Models\EvalCase;
use App\Models\EvalRun;
use Illuminate\Support\Facades\Http;

function proposerAnswer(): array
{
    return anthropicAnswer([['type' => 'text', 'text' => json_encode([
        'reply' => ['try' => 'no', 'reason' => 'Too small for her voice.'],
        'tagging' => ['try' => 'yes', 'reason' => 'Cheap and good at short labels.'],
        'extraction' => ['try' => 'yes', 'reason' => 'Handles long structured output.'],
    ])]], 'claude-opus-5-5');
}

// Story 2: one call proposes where a new model fits, Josh is told, and nothing goes live.
it('proposes where a new model could be tried in one recorded call, and tells Josh', function (): void {
    donnaExists();
    $model = AiModel::factory()->proposed()->create(['model_id' => 'claude-haiku-6', 'display_name' => 'Claude Haiku 6']);
    Http::fake(['*/messages' => Http::response(proposerAnswer())]);

    ProposeCapabilities::dispatchSync($model);
    ProposeCapabilities::dispatchSync($model);

    $fits = $model->capabilities()->get()->keyBy(fn ($row) => $row->capability->value);

    expect($fits)->toHaveCount(3)
        ->and($fits->every(fn ($row) => $row->fit === CapabilityFit::Proposed))->toBeTrue()
        ->and($fits['tagging']->recommended)->toBeTrue()
        ->and($fits['reply']->recommended)->toBeFalse()
        ->and(Cost::query()->sole())
        ->purpose->toBe(CostPurpose::Catalog)
        ->trigger_type->toBe('ai_model')
        ->trigger_id->toBe($model->id)
        ->and(CodeTaskNote::query()->where('kind', CodeTaskNoteKind::ModelNew)->sole()->body)->toContain('Claude Haiku 6', 'no price yet', 'tagging: worth trying')
        ->and($model->fresh()->status)->toBe(AiModelStatus::Proposed)
        ->and(Capability::Tagging->model()->model_id)->toBe('claude-haiku-5-5');
    Http::assertSentCount(1);
});

// Stories 2, 3 and 7: approved and priced, a new model is offered an eval run, which waits for the tap; until then it is never evaluated.
it('offers an eval run once Josh has approved a new model and given its price, and not before', function (): void {
    donnaExists();
    fakeEmbeddings();
    EvalCase::factory()->tagging()->count(2)->create(['input_tokens' => 10_000, 'output_tokens' => 1_000]);
    $model = AiModel::factory()->proposed()->create(['model_id' => 'claude-haiku-6', 'display_name' => 'Claude Haiku 6']);
    $model->capabilities()->create(['capability' => Capability::Tagging, 'fit' => CapabilityFit::Proposed, 'recommended' => true]);

    // Only proposed: not evaluated, however asked.
    [$refused] = donnaCalls([['eval_run', ['models' => ['Haiku 6'], 'kinds' => ['tagging']]]], 'Compare Haiku 6 on tagging.', eval: true);

    [$approved, $priced] = donnaCalls([
        ['model_fit', ['model' => 'Haiku 6', 'capability' => 'tagging', 'decision' => 'approve']],
        ['model_price', ['model' => 'claude-haiku-6', 'input' => 0.05, 'output' => 0.25]],
    ], 'Approve Haiku 6 for tagging. It is $0.05 in, $0.25 out.');

    $offer = Action::query()->where('type', ActionType::EvalRun)->sole();

    expect($refused)->toContain('Nothing was proposed')
        ->and($approved)->toContain('approved for tagging', 'no price yet')->not->toContain('Offered')
        ->and($priced)->toContain('$0.05 in, $0.25 out', 'Offered an eval run')
        ->and($model->fresh())
        ->status->toBe(AiModelStatus::Active)
        ->cache_read->toBe('0.005000')
        ->and($offer)
        ->status->toBe(ActionStatus::Pending)
        ->tier->toBe(ActionTier::Spending)
        ->and($offer->payload['models'])->toBe(['tagging' => ['claude-haiku-6']])
        ->and((float) $offer->payload['estimated_usd'])->toBe(round(2 * (10_000 * 0.05 + 1_000 * 0.25) / 1_000_000, 6))
        ->and(EvalRun::query()->exists())->toBeFalse();
});

// Story 2: a rejected fit is never evaluated.
it('never evaluates a model Josh rejected for a capability', function (): void {
    donnaExists();
    fakeEmbeddings();
    EvalCase::factory()->tagging()->create();
    AiModel::factory()->create(['model_id' => 'claude-haiku-6', 'display_name' => 'Claude Haiku 6'])
        ->capabilities()->create(['capability' => Capability::Tagging, 'fit' => CapabilityFit::Proposed]);

    [$rejected] = donnaCalls([['model_fit', ['model' => 'Haiku 6', 'capability' => 'tagging', 'decision' => 'reject']]], 'No to Haiku 6 for tagging.');
    [$refused] = donnaCalls([['eval_run', ['models' => ['Haiku 6'], 'kinds' => ['tagging']]]], 'Compare Haiku 6 on tagging.', eval: true);

    expect($rejected)->toContain('rejected for tagging')
        ->and($refused)->toContain('Josh rejected Claude Haiku 6 for tagging')
        ->and(Action::query()->where('type', ActionType::EvalRun)->exists())->toBeFalse();
});
