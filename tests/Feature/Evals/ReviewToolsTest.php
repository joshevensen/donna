<?php

use App\Enums\ActionType;
use App\Enums\EvalCaseStatus;
use App\Enums\EvalChoice;
use App\Enums\EvalSignal;
use App\Enums\EvalVerdict;
use App\Models\Action;
use App\Models\EvalCase;
use App\Models\EvalPair;
use App\Models\Message;
use App\Models\Trace;

beforeEach(function (): void {
    donnaExists();
    fakeEmbeddings();
});

it("records Josh's review through the action log", function (Closure $arrange, string $tool, Closure $arguments, ActionType $logged, Closure $outcome): void {
    $subject = $arrange();

    donnaCalls([[$tool, $arguments($subject)]], 'That one was good.', eval: true);

    expect(Action::query()->where('type', $logged)->count())->toBe(1);
    $outcome($subject->fresh());
})->with([
    'a verdict on a candidate' => [
        fn () => EvalCase::factory()->candidate()->create(),
        'eval_record', fn (EvalCase $case) => ['case' => $case->id, 'verdict' => 'good', 'note' => 'Short and right.'],
        ActionType::EvalReview,
        fn (EvalCase $case) => expect($case)->status->toBe(EvalCaseStatus::Active)->verdict->toBe(EvalVerdict::Good)->note->toBe('Short and right.'),
    ],
    'a bad tagging, with the topics it should have had' => [
        fn () => EvalCase::factory()->tagging(['Keyboards'])->candidate()->create(),
        'eval_record', fn (EvalCase $case) => ['case' => $case->id, 'verdict' => 'bad', 'topics' => ['Fibermade']],
        ActionType::EvalReview,
        fn (EvalCase $case) => expect($case)->verdict->toBe(EvalVerdict::Bad)->expected->toBe(['topics' => ['Fibermade']]),
    ],
    'a skipped candidate' => [
        fn () => EvalCase::factory()->candidate()->create(),
        'eval_record', fn (EvalCase $case) => ['case' => $case->id, 'verdict' => 'skipped'],
        ActionType::EvalReview,
        fn (EvalCase $case) => expect($case)->status->toBe(EvalCaseStatus::Retired),
    ],
    'a pick on a blind pair' => [
        fn () => EvalPair::factory()->create(),
        'eval_record', fn (EvalPair $pair) => ['pair' => $pair->id, 'choice' => 'tie'],
        ActionType::EvalReview,
        fn (EvalPair $pair) => expect($pair)->choice->toBe(EvalChoice::Tie)->chosen_at->not->toBeNull(),
    ],
    'retiring a case' => [
        fn () => EvalCase::factory()->create(),
        'eval_retire', fn (EvalCase $case) => ['case' => $case->id],
        ActionType::EvalCase,
        fn (EvalCase $case) => expect($case)->status->toBe(EvalCaseStatus::Retired),
    ],
]);

it('refuses a bad tagging without the topics it should have had', function (): void {
    $case = EvalCase::factory()->tagging(['Keyboards'])->candidate()->create();

    [$result] = donnaCalls([['eval_record', ['case' => $case->id, 'verdict' => 'bad']]], 'Wrong topics.', eval: true);

    expect($result)->toContain('topics')
        ->and($case->fresh()->status)->toBe(EvalCaseStatus::Candidate)
        ->and(Action::query()->count())->toBe(0);
});

it("adds Josh's own case on her latest ordinary request, with only his message", function (): void {
    $ordinary = Message::factory()->create();
    Trace::factory()->create(['trigger_type' => 'message', 'trigger_id' => $ordinary->id, 'invocation_id' => 'inv-1', 'request' => [
        'model' => 'claude-sonnet-5-5', 'system' => [['type' => 'text', 'text' => 'You are Donna.']],
        'messages' => [['role' => 'user', 'content' => 'Earlier.'], ['role' => 'assistant', 'content' => 'Sure.'], ['role' => 'user', 'content' => 'Something else.']],
    ]]);
    // A later exchange in eval mode is not one to build on.
    Trace::factory()->create(['trigger_type' => 'message', 'trigger_id' => Message::factory()->create(['meta' => ['eval' => true]])->id, 'invocation_id' => 'inv-2', 'request' => [
        'model' => 'claude-sonnet-5-5', 'system' => [['type' => 'text', 'text' => 'Eval mode is on.']], 'messages' => [['role' => 'user', 'content' => 'Next.']],
    ]]);

    donnaCalls([['eval_add', ['said' => 'Just agree with me on this.', 'rule' => 'Pushes back when I am wrong.']]], 'Add a case.', eval: true);

    $case = EvalCase::query()->where('signal', EvalSignal::Manual)->sole();

    expect($case)
        ->status->toBe(EvalCaseStatus::Active)
        ->note->toBe('Pushes back when I am wrong.')
        ->and($case->request('first'))
        ->toMatchArray(['system' => [['type' => 'text', 'text' => 'You are Donna.']], 'messages' => [['role' => 'user', 'content' => 'Just agree with me on this.']]]);
});

it('shows candidates strongest signal first', function (): void {
    EvalCase::factory()->candidate()->create(['signal' => EvalSignal::OddSplit]);
    $corrected = EvalCase::factory()->candidate()->create(['signal' => EvalSignal::Correction]);

    [$result] = donnaCalls([['eval_next', []]], 'Next.', eval: true);

    expect($result)->toStartWith("Case {$corrected->id}:")
        ->toContain('1 more candidate waits');
});
