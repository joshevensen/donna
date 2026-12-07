<?php

use App\Enums\ActionStatus;
use App\Enums\ActionTier;
use App\Enums\ActionType;
use App\Enums\EvalRunKind;
use App\Http\Resources\ActionResource;
use App\Models\Action;
use App\Models\EvalCase;
use App\Models\EvalRun;
use App\Models\Topic;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

it('waits for the tap before a comparison runs, with an estimate from the frozen counts', function (): void {
    donnaExists();
    fakeEmbeddings();
    Notification::fake();
    Topic::factory()->create(['name' => 'Fibermade']);
    EvalCase::factory()->tagging(['Fibermade'])->count(2)->create(['input_tokens' => 50_000, 'output_tokens' => 10_000]);
    // Never in a comparison of tagging: another kind, and a retired case.
    EvalCase::factory()->create(['input_tokens' => 900_000]);
    EvalCase::factory()->tagging()->retired()->create(['input_tokens' => 900_000]);

    donnaCalls([['eval_run', ['models' => ['claude-haiku-5-5'], 'kinds' => ['tagging']]]], 'Compare Haiku on tagging.', eval: true);

    $action = Action::query()->where('type', ActionType::EvalRun)->sole();
    $perCase = (50_000 * config('donna.pricing.models.claude-haiku-5-5.input') + 10_000 * config('donna.pricing.models.claude-haiku-5-5.output')) / 1_000_000;

    expect($action)
        ->status->toBe(ActionStatus::Pending)
        ->tier->toBe(ActionTier::Spending)
        ->and((float) $action->payload['estimated_usd'])->toBe(round(2 * $perCase, 6))
        ->and((new ActionResource($action))->resolve()['text'])->toContain('Tagging: claude-haiku-5-5', '2 cases', '$0.02')
        ->and(EvalRun::query()->count())->toBe(0);

    Http::fake(['*/messages' => Http::response(taggerAnswer([Topic::query()->value('id')], []))]);

    joshTaps($action)->assertOk();

    expect(EvalRun::query()->sole())
        ->kind->toBe(EvalRunKind::OnDemand)
        ->action_id->toBe($action->id)
        ->reportMessage->not->toBeNull()
        ->and($action->fresh()->status)->toBe(ActionStatus::Executed);
    Http::assertSentCount(2);
});
