<?php

use App\Enums\EvalCaseStatus;
use App\Enums\EvalVerdict;
use App\Models\EvalCase;
use App\Models\Message;

it('makes the reply before the message an active case, with the verdict and reason Josh gave', function () {
    donnaExists();
    fakeEmbeddings();
    $question = Message::factory()->create();
    $earlier = Message::factory()->replyTo($question)->create();

    [$first] = donnaCalls([['flag_reply', ['rating' => 'bad', 'note' => 'Took his side on Anita.']]]);

    expect(EvalCase::sole())
        ->message_id->toBe($earlier->id)
        ->status->toBe(EvalCaseStatus::Active)
        ->verdict->toBe(EvalVerdict::Bad)
        ->note->toBe('Took his side on Anita.')
        ->and($first)->toContain("reply #{$earlier->id}");

});

it('says so when there is no earlier reply to flag', function () {
    donnaExists();
    fakeEmbeddings();

    [$result] = donnaCalls([['flag_reply', ['rating' => 'good']]]);

    expect($result)->toContain('no earlier reply')
        ->and(EvalCase::count())->toBe(0);
});
