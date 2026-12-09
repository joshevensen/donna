<?php

use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Enums\AiModelStatus;
use App\Enums\Capability;
use App\Enums\CapabilityFit;
use App\Models\Action;
use App\Models\AiModel;
use App\Models\CapabilitySetting;

// Story 9: on Josh's own word, a model and a margin change at once, and both are in the history.
it('sets a model and a margin on Josh\'s word at once, and shows both in the history', function (): void {
    donnaExists();
    fakeEmbeddings();
    AiModel::query()->where('model_id', 'claude-haiku-5-5')->sole()->capabilities()->where('capability', Capability::Tagging)->update(['score' => 0.9]);

    [$set, $margin, $history] = donnaCalls([
        ['model_set', ['model' => 'Sonnet 5.5', 'capability' => 'tagging']],
        ['capability_set', ['capability' => 'tagging', 'margin' => 0.1]],
        ['model_history', []],
    ], 'Use Sonnet 5.5 for tagging, and give it a 0.1 margin.');

    expect(Capability::Tagging->model()->model_id)->toBe('claude-sonnet-5-5')
        ->and(CapabilitySetting::query()->where('capability', Capability::Tagging)->sole()->margin)->toBe(0.1)
        ->and(Action::query()->pluck('status')->unique()->all())->toBe([ActionStatus::Executed])
        ->and($set)->toContain('now uses Claude Sonnet 5.5')
        ->and($margin)->toContain('margin 0.10')
        ->and($history)->toContain('Tagging: use Claude Sonnet 5.5 instead of Claude Haiku 5.5', "on Josh's word; scores then 0.90 → unscored; applied", 'Tagging: margin 0.10');
});

// Story 3 and 2: a model with no price, not approved there, or retired can't be set.
it('refuses to set a model that can\'t be used for the capability', function (Closure $model): void {
    donnaExists();
    fakeEmbeddings();
    $model = $model();

    [$said] = donnaCalls([['model_set', ['model' => $model->model_id, 'capability' => 'tagging']]], "Use {$model->display_name} for tagging.");

    expect($said)->toContain('Nothing was changed')
        ->and(Action::query()->where('type', ActionType::ModelSet)->exists())->toBeFalse()
        ->and(Capability::Tagging->model()->model_id)->toBe('claude-haiku-5-5');
})->with([
    'no price' => [fn () => AiModel::factory()->unpriced()->approvedFor(Capability::Tagging)->create()],
    'rejected there' => [fn () => tap(AiModel::factory()->create(), fn (AiModel $model) => $model->capabilities()->create(['capability' => Capability::Tagging, 'fit' => CapabilityFit::Rejected]))],
    'retired' => [fn () => AiModel::factory()->approvedFor(Capability::Tagging)->create(['status' => AiModelStatus::Retired])],
]);

// Open question 2: which models take `effort` is checked against the API's flags, and the card warns rather than changes it.
it('warns when the model\'s API flags don\'t confirm the effort the capability uses', function (array $effort, bool $warns): void {
    donnaExists();
    fakeEmbeddings();
    config(['donna.models.reply.effort' => 'high']);
    $model = AiModel::factory()->approvedFor(Capability::Reply)->create(['api_capabilities' => ['effort' => $effort, 'structured_outputs' => ['supported' => true], 'batch' => ['supported' => true]]]);

    [$said] = donnaCalls([['model_set', ['model' => $model->model_id, 'capability' => 'reply']]], "Use {$model->display_name} for replies.");

    expect(Capability::Reply->model()->id)->toBe($model->id)
        ->and(str_contains($said, 'may not accept effort "high"'))->toBe($warns)
        ->and(str_contains(Action::query()->sole()->payload['card'], 'may not accept effort "high"'))->toBe($warns);
})->with([
    'the level is listed' => [['supported' => true, 'high' => ['supported' => true]], false],
    'effort is not supported' => [['supported' => false], true],
    'the level is not listed' => [['supported' => true, 'high' => ['supported' => false]], true],
]);
