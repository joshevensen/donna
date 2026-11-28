<?php

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\Repository;

it('saves the suggestion as a proposed project that is not tracked yet', function () {
    ['josh' => $josh] = donnaExists();
    fakeEmbeddings();

    donnaCalls([['propose_project', ['name' => 'Wool Sorter', 'summary' => 'Third week running he\'s sketched this.']]]);

    expect(Project::sole())
        ->name->toBe('Wool Sorter')
        ->status->toBe(ProjectStatus::Proposed)
        ->tier->toBeNull()
        ->owner_person_id->toBe($josh->id)
        ->and(Project::query()->tracked()->exists())->toBeFalse();
});

it('does not propose a project it already has', function () {
    donnaExists();
    fakeEmbeddings();
    Project::factory()->parked()->create(['name' => 'Storyrift']);

    [$result] = donnaCalls([['propose_project', ['name' => 'storyrift']]]);

    expect(Project::count())->toBe(1)
        ->and($result)->toContain('parked');
});

// Story: when a repo isn't part of any project, Donna proposes one for it; it stays proposed until Josh agrees.
it('ties the repos a proposal is for to it, without making them part of a tracked project', function () {
    donnaExists();
    fakeEmbeddings();
    $site = Repository::factory()->named('fibermade-website')->create();
    $taken = Repository::factory()->named('fibermade-app')->create(['project_id' => Project::factory()->create(['name' => 'Fibermade'])->id]);

    [$result] = donnaCalls([['propose_project', ['name' => 'Fibermade Website', 'repositories' => ['fibermade-website', 'fibermade-app', 'nope']]]]);

    $proposal = Project::query()->where('name', 'Fibermade Website')->sole();

    expect($result)->toContain('Repos it is for: fibermade-website.')
        ->toContain('Not linked (no one repo of that name, or already in a project): fibermade-app, nope.')
        ->and($proposal->status)->toBe(ProjectStatus::Proposed)
        ->and($site->refresh())->project_id->toBe($proposal->id)
        ->and($site->isInProject())->toBeFalse()
        ->and($taken->refresh()->project->name)->toBe('Fibermade');
});
