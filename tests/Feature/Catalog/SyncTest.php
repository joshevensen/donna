<?php

use App\Catalog\Jobs\ProposeCapabilities;
use App\Enums\AiModelStatus;
use App\Enums\Capability;
use App\Enums\CodeTaskNoteKind;
use App\Models\AiModel;
use App\Models\CodeTaskNote;
use App\Notifications\ModelLeaving;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Fakes\FakeModelList;

// Story 1: a new model in Anthropic's list becomes a proposed row, and the proposal is queued.
it('adds a new model as proposed and queues the proposal, once', function (): void {
    Queue::fake();
    fakeModels([
        FakeModelList::model('claude-haiku-6', 'Claude Haiku 6'),
        // Already known: the seeded row, and a dated ID of it.
        FakeModelList::model('claude-sonnet-5-5', 'Claude Sonnet 5.5'),
        FakeModelList::model('claude-sonnet-5-5-20261001', 'Claude Sonnet 5.5'),
        // On its way out before Donna ever saw it: never news.
        FakeModelList::model('claude-old-4', 'Claude Old 4', 'retired'),
    ]);

    $this->artisan('donna:models:sync')->assertSuccessful();
    $this->artisan('donna:models:sync')->assertSuccessful();

    $new = AiModel::query()->where('model_id', 'claude-haiku-6')->sole();

    expect($new)
        ->status->toBe(AiModelStatus::Proposed)
        ->display_name->toBe('Claude Haiku 6')
        ->isPriced()->toBeFalse()
        ->and($new->api_capabilities['effort']['medium']['supported'])->toBeTrue()
        ->and(AiModel::query()->count())->toBe(5);
    Queue::assertPushed(ProposeCapabilities::class, 1);
});

// Story 4: a model Donna uses being retired is told to Josh, in chat and by push, once, and nothing changes.
it('tells Josh once when a model Donna uses is deprecated or retired', function (string $lifecycle, ?string $retiresAt, string $told): void {
    ['user' => $user] = donnaExists();
    Notification::fake();
    fakeModels([FakeModelList::model('claude-haiku-5-5', 'Claude Haiku 5.5', $lifecycle, $retiresAt)]);

    $this->artisan('donna:models:sync')->assertSuccessful();
    $this->artisan('donna:models:sync')->assertSuccessful();

    $note = CodeTaskNote::query()->where('kind', CodeTaskNoteKind::ModelLeaving)->sole();

    expect($note->body)->toContain('Claude Haiku 5.5', 'tagging', $told)
        ->and(AiModel::query()->where('model_id', 'claude-haiku-5-5')->value('status'))->toBe(AiModelStatus::from($lifecycle))
        ->and(Capability::Tagging->model()->model_id)->toBe('claude-haiku-5-5');
    Notification::assertSentToTimes($user, ModelLeaving::class, 1);
})->with([
    'deprecated, with a date' => ['deprecated', '2027-03-01T00:00:00Z', 'retires on February 28, 2027'],
    'deprecated, no date given' => ['deprecated', null, 'Anthropic gave no retirement date'],
    'retired' => ['retired', '2026-12-08T00:00:00Z', 'Calls to it fail from now on'],
]);

it('says nothing when a model Donna doesn\'t use is deprecated', function (): void {
    donnaExists();
    Notification::fake();
    fakeModels([FakeModelList::model('claude-opus-5-5', 'Claude Opus 5.5', 'deprecated', '2027-03-01T00:00:00Z')]);

    $this->artisan('donna:models:sync')->assertSuccessful();

    expect(AiModel::query()->where('model_id', 'claude-opus-5-5')->value('status'))->toBe(AiModelStatus::Deprecated)
        ->and(CodeTaskNote::query()->exists())->toBeFalse();
    Notification::assertNothingSent();
});
