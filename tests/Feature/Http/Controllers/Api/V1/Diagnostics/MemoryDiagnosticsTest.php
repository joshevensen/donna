<?php

use App\Models\CharacterProfile;
use App\Models\Fact;
use App\Models\Message;
use App\Models\Person;
use App\Models\Project;
use App\Models\Topic;
use App\Models\User;

use function Pest\Laravel\travelTo;

/*
 | The diagnostics API, memory (task 4): what Donna knows, and where each
 | piece came from, so Claude Code can judge its quality.
 */

beforeEach(function () {
    donnaExists();
    $this->withToken(User::first()->createToken('diagnostics', ['diagnostics'])->plainTextToken);
});

// AC-3: each fact with when and from which message it came, and who and what it is about.
it('shows each fact with when and from which message it came, and what it is about', function () {
    $said = Message::factory()->create(['body' => 'Kristen wants to do the Houston show with Bad Frog.']);
    $kristen = Person::factory()->create(['name' => 'Kristen']);
    $badFrog = Project::factory()->create(['name' => 'Bad Frog']);
    $shows = Topic::factory()->create(['name' => 'Yarn shows']);
    travelTo('2026-11-25 09:00:00');
    $fact = Fact::factory()
        ->hasAttached($kristen, relationship: 'people')
        ->hasAttached($badFrog, relationship: 'projects')
        ->hasAttached($shows, relationship: 'topics')
        ->create(['statement' => 'Kristen wants to do the Houston show.', 'source_message_id' => $said->id]);

    $listed = $this->getJson('/api/v1/diagnostics/memory')->assertOk()->json('data.facts.0');

    expect($listed)->toMatchArray([
        'id' => $fact->id,
        'statement' => 'Kristen wants to do the Houston show.',
        'source_message_id' => $said->id,
        'about' => ['people' => ['Kristen'], 'projects' => ['Bad Frog'], 'topics' => ['Yarn shows']],
    ])->and($listed['created_at'])->toStartWith('2026-11-25T09:00:00');
});

// AC-3: topics with the message they first came up in; people, projects, and every character version without its text.
it('shows topics with their first message, people, projects, and each character version newest first', function () {
    $topic = Topic::factory()->create(['name' => 'Mechanical keyboards']);
    $first = Message::factory()->hasAttached($topic)->create(['created_at' => '2026-11-01 15:00:00']);
    Message::factory()->hasAttached($topic)->create(['created_at' => '2026-11-20 15:00:00']);
    Person::factory()->create(['name' => 'Kristen', 'relationship' => 'wife']);
    Project::factory()->create(['name' => 'Storyrift']);
    $proposal = Message::factory()->create();
    $proposed = CharacterProfile::factory()->proposed()->create(['proposed_in_message_id' => $proposal->id]);

    $memory = $this->getJson('/api/v1/diagnostics/memory')->assertOk()->json('data');

    expect(collect($memory['topics'])->firstWhere('id', $topic->id)['first_message_id'])->toBe($first->id)
        ->and(collect($memory['people'])->pluck('name')->all())->toEqualCanonicalizing(['Josh', 'Donna', 'Kristen'])
        ->and(collect($memory['projects'])->pluck('name')->all())->toBe(['Storyrift'])
        ->and(collect($memory['character'])->pluck('version')->all())->toBe([2, 1])
        ->and($memory['character'][0])->toMatchArray(['id' => $proposed->id, 'status' => 'proposed', 'proposed_in_message_id' => $proposal->id])
        ->and($memory['character'][0])->not->toHaveKey('body');
});

// AC-3: active facts by default; what they replaced only when asked.
it('lists only active facts unless superseded ones are asked for', function (string $query, bool $withFormer) {
    $current = Fact::factory()->create(['statement' => 'Fibermade pricing is $29 a month.']);
    $former = Fact::factory()->supersededBy($current)->create(['statement' => 'Fibermade pricing is $19 a month.']);

    $listed = collect($this->getJson("/api/v1/diagnostics/memory{$query}")->assertOk()->json('data.facts'));

    expect($listed->pluck('id')->all())->toEqualCanonicalizing($withFormer ? [$current->id, $former->id] : [$current->id]);

    if ($withFormer) {
        expect($listed->firstWhere('id', $former->id)['superseded_by_id'])->toBe($current->id);
    }
})->with([
    'by default' => ['', false],
    'with include_superseded' => ['?include_superseded=1', true],
]);

// AC-3: narrowed by text, across facts and topics.
it('narrows facts and topics to those containing the search text', function () {
    $pricing = Fact::factory()->create(['statement' => 'Fibermade PRICING is $29 a month.']);
    Fact::factory()->create(['statement' => 'Josh drinks his coffee black.']);
    $named = Topic::factory()->create(['name' => 'Pricing tiers']);
    $summarised = Topic::factory()->create(['name' => 'Launch', 'summary' => 'Settling the pricing before August.']);
    Topic::factory()->create(['name' => 'Mechanical keyboards']);

    $memory = $this->getJson('/api/v1/diagnostics/memory?q=pricing')->assertOk()->json('data');

    expect(collect($memory['facts'])->pluck('id')->all())->toBe([$pricing->id])
        ->and(collect($memory['topics'])->pluck('id')->all())->toEqualCanonicalizing([$named->id, $summarised->id]);
});

// AC-3: each section is limited on its own.
it('limits each section to the number asked for', function () {
    Fact::factory()->count(3)->create();
    Topic::factory()->count(3)->create();

    $memory = $this->getJson('/api/v1/diagnostics/memory?limit=2')->assertOk()->json('data');

    expect($memory['facts'])->toHaveCount(2)
        ->and($memory['topics'])->toHaveCount(2);
});
