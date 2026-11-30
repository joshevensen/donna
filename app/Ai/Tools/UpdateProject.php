<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Actions\Change;
use App\Ai\Contracts\Classified;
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

class UpdateProject implements Classified, Tool
{
    public function __construct(
        private SubjectResolver $subjects,
        private ProjectLinker $links,
        private Actions $actions,
    ) {}

    public static function changes(): array
    {
        return [ActionType::ProjectUpdate];
    }

    public function name(): string
    {
        return 'update_project';
    }

    public function description(): string
    {
        return 'Set a project\'s priority, status, owner, name, or summary once Josh has said so — including "yes, track it" '
            .'for one you proposed (status active). If Josh tells you outright about a project you have not seen, this creates it. '
            .'Only the fields you pass are changed.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate([
            'project' => ['required', 'string', 'max:255'],
            'new_name' => ['nullable', 'string', 'max:255'],
            'aliases' => ['nullable', 'array'],
            'aliases.*' => ['string', 'max:255'],
            'tier' => ['nullable', Rule::enum(ProjectTier::class)],
            'status' => ['nullable', Rule::in(['active', 'parked', 'dropped'])],
            'owner' => ['nullable', 'string', 'max:255'],
            'summary' => ['nullable', 'string', 'max:5000'],
        ]);

        return $this->actions->once(ActionType::ProjectUpdate, ['update_project', $input], fn (): Change|string => $this->update($input));
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function update(array $input): Change|string
    {
        $project = $this->subjects->project($input['project']);
        $created = $project === null;

        $project ??= new Project([
            'name' => trim($input['project']),
            'status' => ProjectStatus::Active,
            'owner_person_id' => $this->subjects->person('Josh')->id,
        ]);

        $project->fill(array_filter([
            'name' => $input['new_name'] ?? null,
            'tier' => $input['tier'] ?? null,
            'status' => $input['status'] ?? null,
            'summary' => $input['summary'] ?? null,
            'owner_person_id' => isset($input['owner']) ? $this->subjects->person($input['owner'], create: true)->id : null,
        ], filled(...)));

        if (! empty($input['aliases'])) {
            $project->aliases = collect([...$project->aliases, ...$input['aliases']])->unique()->values()->all();
        }

        $changed = array_keys($project->getDirty());

        if (! $created && $changed === []) {
            // Its topics may have been named since: the link is refreshed either way, as before.
            $this->links->linkProject($project);

            return "{$project->name} (project #{$project->id}) is already that way. Nothing changed.";
        }

        if ($created || $project->isDirty('status')) {
            $project->status_changed_at = now();
        }

        $project->save();
        $project->load('owner');

        $this->links->linkProject($project);

        $now = implode(', ', array_filter([$project->tier?->value, $project->status->value]));

        return new Change(
            message: ($created ? 'Now tracking' : 'Updated')." {$project->name} (project #{$project->id}): {$now}".($project->owner === null ? '.' : ", owned by {$project->owner->name}."),
            summary: ($created ? 'Started tracking' : 'Updated')." {$project->name} (project #{$project->id}): {$now}",
            payload: ['project_id' => $project->id, 'created' => $created, 'changed' => $changed],
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('The project\'s current name.')->required(),
            'new_name' => $schema->string()->description('Only to rename it.'),
            'aliases' => $schema->array()->items($schema->string())->description('Other names it goes by, to add.'),
            'tier' => $schema->string()->enum(ProjectTier::class)->description('main: brings in money and gets the focus. secondary: aligned. fun: how he decompresses.'),
            'status' => $schema->string()->enum(['active', 'parked', 'dropped']),
            'owner' => $schema->string()->description('Whose project it is, e.g. "Josh" or "Kristen".'),
            'summary' => $schema->string()->description('What it is and where it stands. Replaces the old summary.'),
        ];
    }
}
