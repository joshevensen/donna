<?php

namespace App\Ai\Tools;

use App\Enums\ProjectStatus;
use App\Enums\ProjectTier;
use App\Memory\ProjectLinker;
use App\Memory\SubjectResolver;
use App\Models\Project;
use App\Models\Repository;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class ProposeProject implements Tool
{
    public function __construct(
        private SubjectResolver $subjects,
        private ProjectLinker $links,
    ) {}

    public function name(): string
    {
        return 'propose_project';
    }

    public function description(): string
    {
        return 'Record that something looks like a real project, so the question of tracking it is not lost. '
            .'Call it as you ask Josh whether to track it. It is not tracked until he says yes; then use update_project. '
            .'When you are proposing it for a GitHub repo that is in no project, name the repo in `repositories`.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'summary' => ['nullable', 'string', 'max:5000'],
            'owner' => ['nullable', 'string', 'max:255'],
            'tier' => ['nullable', Rule::enum(ProjectTier::class)],
            'repositories' => ['nullable', 'array'],
            'repositories.*' => ['string', 'max:255'],
        ]);

        $existing = $this->subjects->project($input['name']);

        if ($existing !== null) {
            return "You already have {$existing->name} (project #{$existing->id}, {$existing->status->value})."
                .(empty($input['repositories']) ? '' : ' To make a repo part of it, use link_repository.');
        }

        $project = Project::create([
            'name' => trim($input['name']),
            'summary' => $input['summary'] ?? null,
            'owner_person_id' => $this->subjects->person($input['owner'] ?? 'Josh', create: true)->id,
            'tier' => $input['tier'] ?? null,
            'status' => ProjectStatus::Proposed,
            'status_changed_at' => now(),
        ]);

        $this->links->linkProject($project);

        return "Saved as a proposal (project #{$project->id}). It is not tracked until Josh says yes."
            .$this->linkRepositories($project, $input['repositories'] ?? []);
    }

    /**
     * Tie the repos the proposal is for to it. They count as part of the
     * project once Josh agrees to it, and are not offered for a proposal again.
     *
     * @param  list<string>  $names
     */
    private function linkRepositories(Project $project, array $names): string
    {
        if ($names === []) {
            return '';
        }

        $repositories = Repository::query()->active()->with('project')->get();
        $linked = [];
        $skipped = [];

        foreach ($names as $name) {
            $repository = $repositories->first(fn (Repository $repository): bool => strcasecmp($repository->name, trim($name)) === 0
                || strcasecmp($repository->fullName(), trim($name)) === 0);

            // A repo that is already part of a tracked project stays there until Josh says otherwise.
            if ($repository === null || $repository->isInProject()) {
                $skipped[] = $name;

                continue;
            }

            $repository->update(['project_id' => $project->id]);
            $linked[] = $repository->displayName();
        }

        return ($linked === [] ? '' : ' Repos it is for: '.implode(', ', $linked).'.')
            .($skipped === [] ? '' : ' Not linked (no such repo, or already in a project): '.implode(', ', $skipped).'.');
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->required(),
            'summary' => $schema->string()->description('What it is and why it looks like a project.'),
            'owner' => $schema->string()->description('Whose project it is. Defaults to Josh.'),
            'tier' => $schema->string()->enum(ProjectTier::class)->description('Only if it is already obvious.'),
            'repositories' => $schema->array()->items($schema->string())->description('The GitHub repos this project is for, by name, when you are proposing it for a repo that has none.'),
        ];
    }
}
