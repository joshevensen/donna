<?php

use App\Models\Action;
use App\Models\Fact;
use App\Models\Person;
use Illuminate\Support\Facades\DB;

it('deletes the fact, every earlier version of it, and their links — and nothing else', function () {
    ['josh' => $josh] = donnaExists();
    fakeEmbeddings();
    $current = Fact::factory()->hasAttached($josh, relationship: 'people')->create();
    $previous = Fact::factory()->hasAttached($josh, relationship: 'people')->supersededBy($current)->create();
    Fact::factory()->supersededBy($previous)->create();
    $unrelated = Fact::factory()->hasAttached($josh, relationship: 'people')->create();

    [$result] = donnaCalls([['forget_fact', ['fact_id' => $current->id]]]);

    expect(Fact::pluck('id')->all())->toBe([$unrelated->id])
        ->and(DB::table('fact_subjects')->pluck('fact_id')->all())->toBe([$unrelated->id])
        ->and(Person::josh()->is($josh))->toBeTrue()
        ->and($result)->toContain('2 earlier version(s)');
});

// phase-5.md: remembering what was forgotten would defeat it.
it('logs the forgetting with the fact\'s number and none of its words', function () {
    donnaExists();
    fakeEmbeddings();
    $fact = Fact::factory()->create(['statement' => 'The alarm code is 4471.']);

    donnaCalls([['forget_fact', ['fact_id' => $fact->id]]], said: 'Forget the alarm code.');

    $logged = Action::query()->sole();

    expect($logged->payload)->toBe(['fact_id' => $fact->id, 'fact_ids' => [$fact->id]])
        ->and(json_encode($logged->getAttributes()))->not->toContain('4471');
});
