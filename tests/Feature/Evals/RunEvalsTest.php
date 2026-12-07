<?php

use App\Ai\Agents\ReplyJudge;
use App\Enums\CostPurpose;
use App\Enums\EvalChoice;
use App\Enums\EvalResultStatus;
use App\Enums\EvalRunKind;
use App\Enums\EvalRunStatus;
use App\Enums\EvalVerdict;
use App\Evals\EvalRuns;
use App\Models\Action;
use App\Models\Cost;
use App\Models\EvalCase;
use App\Models\EvalPair;
use App\Models\EvalResult;
use App\Models\EvalRun;
use App\Models\Fact;
use App\Models\Message;
use App\Models\Person;
use App\Models\Topic;
use App\Models\Trace;
use App\Notifications\EvalsDropped;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

/**
 * The Messages API's answer to a replayed request.
 *
 * @param  list<array<string, mixed>>  $content
 * @return array<string, mixed>
 */
function anthropicAnswer(array $content, string $model = 'claude-haiku-5-5'): array
{
    return [
        'id' => 'msg_replay',
        'type' => 'message',
        'role' => 'assistant',
        'model' => $model,
        'content' => $content,
        'stop_reason' => 'end_turn',
        'usage' => ['input_tokens' => 1000, 'output_tokens' => 50, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 0],
    ];
}

/**
 * A tagger's answer, as the replay gets it back.
 *
 * @param  list<int>  $ids
 * @param  list<string>  $new
 */
function taggerAnswer(array $ids, array $new): array
{
    return anthropicAnswer([['type' => 'text', 'text' => json_encode(['existing_topic_ids' => $ids, 'new_topics' => $new])]]);
}

/**
 * A weekly run on the tagger's model, worked through to its report.
 */
function runTaggingEvals(): EvalRun
{
    return app(EvalRuns::class)->start(EvalRunKind::Weekly, ['tagging' => ['claude-haiku-5-5']])->refresh();
}

beforeEach(function (): void {
    donnaExists();
    Notification::fake();
});

it('replays a reply on another model without running the tool it asks for', function (): void {
    $case = EvalCase::factory()->create();
    Http::fake(['*/messages' => Http::response(anthropicAnswer([
        ['type' => 'text', 'text' => "I'll remember that."],
        ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'remember', 'input' => ['statement' => 'Josh is going to the meetup.']],
    ]))]);
    ReplyJudge::fake([['score' => 5, 'reason' => 'Fine.']]);

    $run = app(EvalRuns::class)->start(EvalRunKind::OnDemand, ['reply' => ['claude-haiku-5-5']])->refresh();

    Http::assertSent(fn (Request $request): bool => $request['model'] === 'claude-haiku-5-5'
        && ! isset($request['stream'])
        && ! isset($request['system'][0]['cache_control'])
        && $request['messages'] === $case->request('first')['messages']);

    expect(EvalResult::query()->sole())
        ->status->toBe(EvalResultStatus::Complete)
        ->tool_calls->toBe([['name' => 'remember', 'input' => ['statement' => 'Josh is going to the meetup.']]])
        ->and(Fact::query()->count())->toBe(0)
        ->and(Action::query()->count())->toBe(0)
        ->and(Trace::query()->where('purpose', CostPurpose::Eval)->pluck('model')->all())->toBe([config('donna.evals.judge.model')])
        // The replay and the judge, both paid for by the run.
        ->and(Cost::query()->get()->map(fn (Cost $cost): array => [$cost->purpose, $cost->trigger_type, $cost->trigger_id])->unique()->all())
        ->toBe([[CostPurpose::Eval, 'eval_run', $run->id]])
        ->and(Cost::query()->count())->toBe(2)
        ->and($run->status)->toBe(EvalRunStatus::Complete);
});

it('keeps the first-step score when the last step is refused on another model', function (): void {
    EvalCase::factory()->twoSteps()->create();
    Http::fake(['*/messages' => Http::sequence()
        ->push(anthropicAnswer([['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'recall', 'input' => ['query' => 'meetup']]]))
        ->push(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'thinking blocks cannot be modified']], 400)]);
    ReplyJudge::fake()->preventStrayPrompts();

    app(EvalRuns::class)->start(EvalRunKind::OnDemand, ['reply' => ['claude-haiku-5-5']]);

    expect(EvalResult::query()->sole())
        ->status->toBe(EvalResultStatus::Complete)
        ->score->toBe(1.0)
        ->judge_score->toBeNull()
        ->checks->toHaveKey('last_step');
});

it('scores tagging by code against the topics Josh accepted', function (array|string $existing, array $new, ?array $correction, float $score): void {
    Topic::factory()->create(['name' => 'Fibermade']);
    Topic::factory()->create(['name' => 'Texas trip']);
    EvalCase::factory()->tagging(['Fibermade', 'Texas trip'])->create(
        $correction === null ? [] : ['verdict' => EvalVerdict::Bad, 'expected' => ['topics' => $correction]],
    );
    Http::fake(['*/messages' => Http::response(is_string($existing)
        ? anthropicAnswer([['type' => 'text', 'text' => $existing]])
        : taggerAnswer(Topic::query()->whereIn('name', $existing)->pluck('id')->all(), $new))]);

    runTaggingEvals();

    expect(EvalResult::query()->sole()->score)->toBe($score);
})->with([
    'the same topics' => [['Fibermade', 'Texas trip'], [], null, 1.0],
    'a new name the same as an accepted one' => [['Fibermade'], ['texas trip'], null, 1.0],
    'one of the two' => [['Fibermade'], [], null, 0.5],
    'one too many' => [['Fibermade', 'Texas trip'], ['Keyboards'], null, 0.6667],
    'nothing' => [[], [], null, 0.0],
    "Josh's correction of a bad tagging" => [[], ['Keyboards'], ['Keyboards'], 1.0],
    'no topics when he said there were none' => [[], [], [], 1.0],
    'an answer that is not JSON' => ['Fibermade', [], null, 0.0],
]);

it('posts the weekly table as one bordered message, and pushes only for a drop past the threshold', function (float $before, bool $pushed): void {
    $user = Person::josh()->user;
    EvalRun::factory()->create(['models' => ['tagging' => ['claude-haiku-5-5']], 'summary' => [
        ['kind' => 'tagging', 'model' => 'claude-haiku-5-5', 'score' => $before, 'previous' => null, 'usd' => '0.01', 'cases' => 2, 'failures' => 0, 'dropped' => false],
    ]]);
    $fibermade = Topic::factory()->create(['name' => 'Fibermade']);
    EvalCase::factory()->tagging(['Fibermade'])->create();
    EvalCase::factory()->tagging(['Fibermade', 'Texas trip'])->create();
    EvalCase::factory()->tagging(['Fibermade'])->create();
    Http::fake(['*/messages' => Http::sequence()
        ->push(taggerAnswer([$fibermade->id], []))
        ->push(taggerAnswer([$fibermade->id], []))
        ->push(['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']], 529)]);

    $run = runTaggingEvals();
    $report = Message::query()->whereKey($run->report_message_id)->sole();

    expect($report->isEval())->toBeTrue()
        ->and($report->body)->toContain('| Tagging | claude-haiku-5-5 | 0.75 |')
        ->and($report->body)->toContain('| 3 | 1 |')
        ->and(Message::query()->where('meta->eval_run_id', $run->id)->count())->toBe(1);

    $pushed
        ? Notification::assertSentTo($user, EvalsDropped::class)
        : Notification::assertNothingSent();
})->with([
    'a drop past the threshold' => [1.0, true],
    'a smaller drop' => [0.8, false],
]);

it("reports how often the judge agrees with Josh's picks", function (int $agreeing, string $says): void {
    foreach (range(1, 5) as $pick) {
        $pair = EvalPair::factory()->create(['choice' => EvalChoice::B, 'chosen_at' => now()]);
        $pair->a->update(['judge_score' => 0.5]);
        $pair->b->update(['judge_score' => $pick <= $agreeing ? 0.75 : 0.25]);
    }
    EvalCase::factory()->tagging([])->create();
    Http::fake(['*/messages' => Http::response(taggerAnswer([], []))]);

    $run = runTaggingEvals();

    expect($run->reportMessage->body)->toContain($says);
})->with([
    'agreeing' => [4, 'Judge agreed with 4 of your last 5 picks (80%).'],
    'below the floor' => [2, 'Judge untrusted: agreed with only 2 of your last 5 picks (40%, under 70%).'],
]);
