<?php

use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Enums\CostPurpose;
use App\Enums\EvalCaseStatus;
use App\Enums\EvalKind;
use App\Enums\EvalSignal;
use App\Evals\Freezer;
use App\Evals\Jobs\FindEvalCandidates;
use App\Models\Action;
use App\Models\EvalCase;
use App\Models\Fact;
use App\Models\Message;
use App\Models\Topic;
use App\Models\Trace;

/**
 * An exchange: what Josh said and her reply, a few minutes apart.
 */
function candidateExchange(string $said = 'Should I go to the meetup tonight?', string $reply = 'Go. You said you wanted to meet more builders.', int $axis = 1, int $minutesAgo = 60): Message
{
    $message = Message::factory()->create(['body' => $said, 'embedding' => embedding($axis), 'created_at' => now()->subMinutes($minutesAgo)]);

    return Message::factory()->replyTo($message)->create(['body' => $reply, 'created_at' => now()->subMinutes($minutesAgo - 1)]);
}

/**
 * Josh's next message after a reply, and her answer to it.
 */
function followUp(Message $reply, string $said, int $axis, int $minutesLater = 2): Message
{
    $next = Message::factory()->create(['body' => $said, 'embedding' => embedding($axis), 'created_at' => $reply->created_at->copy()->addMinutes($minutesLater)]);
    Message::factory()->replyTo($next)->create(['created_at' => $next->created_at]);

    return $next;
}

function findCandidates(): void
{
    (new FindEvalCandidates)->handle(app(Freezer::class));
}

beforeEach(function (): void {
    config(['donna.evals.sampled_per_day' => 0]);
});

it('queues a candidate for each signal', function (Closure $arrange, EvalKind $kind, EvalSignal $signal): void {
    $arrange();

    findCandidates();

    expect(EvalCase::query()->sole())
        ->kind->toBe($kind)
        ->signal->toBe($signal)
        ->status->toBe(EvalCaseStatus::Candidate);
})->with([
    'he said it again' => [fn () => followUp(candidateExchange(), 'Should I go to the meetup tonight or not?', axis: 1), EvalKind::Reply, EvalSignal::Rephrase],
    'she corrected a fact after' => [function (): void {
        $next = followUp(candidateExchange(), 'No, that was last year.', axis: 2, minutesLater: 30);
        Action::factory()->of(ActionType::MemoryCorrect)->approved()->create(['repository_id' => null, 'message_id' => $next->reply->id]);
    }, EvalKind::Reply, EvalSignal::Correction],
    'too many bubbles' => [fn () => candidateExchange(reply: implode("\n---\n", array_fill(0, 6, 'A whole thought, said in full.'))), EvalKind::Reply, EvalSignal::OddSplit],
    'a bubble too short' => [fn () => candidateExchange(reply: "Go.\n---\nYou said you wanted to meet more builders."), EvalKind::Reply, EvalSignal::OddSplit],
    'an extracted fact superseded' => [fn () => Fact::factory()->supersededBy(Fact::factory()->create())->create(['source_message_id' => Message::factory()]), EvalKind::Extraction, EvalSignal::ContradictedFact],
    'a sampled tagging' => [function (): void {
        config(['donna.evals.sampled_per_day' => 1]);
        Message::factory()->create()->topics()->attach(Topic::factory()->create());
    }, EvalKind::Tagging, EvalSignal::Sampled],
]);

it('finds nothing in an ordinary day', function (): void {
    // A slower, different next message; a correction declined; a fact
    // remembered by hand and superseded; one bubble of a few words.
    followUp(candidateExchange(), 'Okay, going. What should I bring?', axis: 2);
    $next = followUp(candidateExchange(said: 'Remind me about the dentist.', reply: 'Will do.', axis: 3, minutesAgo: 200), 'Should I go to the meetup tonight?', axis: 3, minutesLater: 15);
    Action::factory()->of(ActionType::MemoryCorrect)->create(['repository_id' => null, 'status' => ActionStatus::Declined, 'message_id' => $next->reply->id]);
    Fact::factory()->supersededBy(Fact::factory()->create())->create(['provenance' => 'remember', 'source_message_id' => Message::factory()]);

    findCandidates();

    expect(EvalCase::query()->count())->toBe(0);
});

it('leaves eval-mode exchanges out', function (): void {
    $reply = candidateExchange(reply: "Go.\n---\nYou said you wanted to meet more builders.");
    $reply->update(['meta' => ['eval' => true]]);

    findCandidates();

    expect(EvalCase::query()->count())->toBe(0);
});

it('keeps the strongest signals when the week is full', function (): void {
    config(['donna.evals.candidates_per_week' => 3]);
    EvalCase::factory()->candidate()->create(['created_at' => now()->subDays(3)]);
    // Flagged by Josh: never counted against the cap.
    EvalCase::factory()->create();

    $odd = candidateExchange(reply: "Go.\n---\nYou said you wanted to meet more builders.", minutesAgo: 30);
    $rephrased = followUp(candidateExchange(minutesAgo: 120), 'Should I go to the meetup tonight or not?', axis: 1);
    $corrected = followUp(candidateExchange(said: 'Where does Sam work?', axis: 4, minutesAgo: 300), 'No, she left.', axis: 5);
    Action::factory()->of(ActionType::MemoryForget)->approved()->create(['repository_id' => null, 'message_id' => $corrected->reply->id]);

    findCandidates();

    expect(EvalCase::query()->where('status', EvalCaseStatus::Candidate)->where('created_at', '>=', now()->subMinute())->pluck('signal')->all())
        ->toEqualCanonicalizing([EvalSignal::Correction, EvalSignal::Rephrase])
        ->and(EvalCase::query()->where('message_id', $odd->id)->exists())->toBeFalse();
});

it('drops a candidate left unreviewed too long, and never finds it again', function (): void {
    $stale = EvalCase::factory()->candidate()->create(['created_at' => now()->subDays(22)]);
    $retired = EvalCase::factory()->retired()->create(['message_id' => candidateExchange(reply: "Go.\n---\nYou said you wanted to meet more builders.")]);

    findCandidates();

    expect(EvalCase::query()->find($stale->id))->toBeNull()
        ->and(EvalCase::query()->pluck('id')->all())->toBe([$retired->id]);
});

it('freezes a candidate from its traces, and marks one whose traces are gone', function (): void {
    $reply = candidateExchange(reply: "Go.\n---\nYou said you wanted to meet more builders.");
    Trace::factory()->create(['purpose' => CostPurpose::Reply, 'trigger_type' => 'message', 'trigger_id' => $reply->in_reply_to_id, 'request' => ['model' => 'claude-sonnet-5-5', 'messages' => [['role' => 'user', 'content' => 'Should I go?']]], 'response' => ['content' => [['type' => 'text', 'text' => 'Go.']]]]);

    $flagged = EvalCase::factory()->create(['requests' => null, 'original_output' => ['text' => 'As Josh saw it.', 'tool_calls' => []]]);

    findCandidates();

    expect(EvalCase::query()->where('message_id', $reply->id)->sole())
        ->replayable->toBeTrue()
        ->original_model->toBe('claude-sonnet-5-5')
        ->and(EvalCase::query()->where('message_id', $reply->id)->sole()->request('first')['messages'][0]['content'])->toBe('Should I go?')
        ->and($flagged->fresh())
        ->replayable->toBeFalse()
        ->original_output->toBe(['text' => 'As Josh saw it.', 'tool_calls' => []]);
});
