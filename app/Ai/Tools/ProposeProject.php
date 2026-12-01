<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Actions\Change;
use App\Ai\Contracts\Classified;
use App\Code\RepositoryFinder;
use App\Enums\ActionType;
use App\Enums\ProjectStatus;
use App\Enums\ProjectTier;
use App\Memory\ProjectLinker;
use App\Memory\SubjectResolver;
use App\Models\Project;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class ProposeProject implements Classified, Tool
{
    public function __construct(
        private SubjectResolver $subjects,
        private ProjectLinker $links,
        private RepositoryFinder $repositories,
        private Actions $actions,
    ) {}

    public static function changes(): array
    {
        return [ActionType::ProjectPropose];
    }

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

        return $this->actions->once(ActionType::ProjectPropose, ['propose_project', $input], function () use ($input): Change {
            $project = Project::create([
                'name' => trim($input['name']),
                'summary' => $input['summary'] ?? null,
                'owner_person_id' => $this->subjects->person($input['owner'] ?? 'Josh', create: true)->id,
                'tier' => $input['tier'] ?? null,
                'status' => ProjectStatus::Proposed,
                'status_changed_at' => now(),
            ]);

            $this->links->linkProject($project);

            $repositories = $this->linkRepositories($project, $input['repositories'] ?? []);

            return new Change(
                message: "Saved as a proposal (project #{$project->id}). It is not tracked until Josh says yes.".$repositories,
                summary: "Proposed tracking {$project->name} (project #{$project->id})",
                payload: ['project_id' => $project->id, 'repository_ids' => $project->repositories()->pluck('id')->all()],
            );
        });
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

        $linked = [];
        $skipped = [];

        foreach ($names as $name) {
            $repository = $this->repositories->repository($name);

            // A repo that is already part of a tracked project stays there until Josh says otherwise.
            if (is_string($repository) || $repository->isInProject()) {
                $skipped[] = $name;

                continue;
            }

            $repository->update(['project_id' => $project->id]);
            $linked[] = $repository->displayName();
        }

        return ($linked === [] ? '' : ' Repos it is for: '.implode(', ', $linked).'.')
            .($skipped === [] ? '' : ' Not linked (no one repo of that name, or already in a project): '.implode(', ', $skipped).'.');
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
