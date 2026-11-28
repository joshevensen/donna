<?php

namespace App\Ai\Tools;

use App\Memory\SubjectResolver;
use App\Models\Repository;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class LinkRepository implements Tool
{
    public function __construct(private SubjectResolver $subjects) {}

    public function name(): string
    {
        return 'link_repository';
    }

    public function description(): string
    {
        return 'Say which project a GitHub repo is part of, or take it out of its project (unlink=true). A project can have several repos; a repo has one project. '
            .'This only changes your own records, never anything on GitHub. Use it when Josh says so ("the website repo is part of Fibermade").';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate([
            'repository' => ['required', 'string', 'max:255'],
            'project' => ['nullable', 'string', 'max:255', 'required_unless:unlink,true'],
            'unlink' => ['nullable', 'boolean'],
        ]);

        // By its own name only: a project's name could stand for several repos.
        $repository = Repository::query()->active()->with('project')->get()
            ->first(fn (Repository $repository): bool => strcasecmp($repository->name, trim($input['repository'])) === 0
                || strcasecmp($repository->fullName(), trim($input['repository'])) === 0);

        if ($repository === null) {
            return "There is no repo called \"{$input['repository']}\". list_repositories shows what there is.";
        }

        if ($input['unlink'] ?? false) {
            $was = $repository->project?->name;
            $repository->update(['project_id' => null]);

            return $was === null
                ? "{$repository->displayName()} wasn't in a project."
                : "{$repository->displayName()} is no longer part of {$was}.";
        }

        $project = $this->subjects->project($input['project']);

        if ($project === null) {
            return "There is no project called \"{$input['project']}\". Propose it with propose_project (naming the repo), or use update_project if Josh has already said to track it.";
        }

        $repository->update(['project_id' => $project->id]);

        return "{$repository->displayName()} is now part of {$project->name} ({$project->status->value}).";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'repository' => $schema->string()->description('The repo\'s name.')->required(),
            'project' => $schema->string()->description('The project\'s name. Not needed with unlink.'),
            'unlink' => $schema->boolean()->description('True to take the repo out of its project.'),
        ];
    }
}
