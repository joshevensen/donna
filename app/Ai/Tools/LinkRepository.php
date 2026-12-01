<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Actions\Change;
use App\Ai\Contracts\Classified;
use App\Code\RepositoryFinder;
use App\Enums\ActionType;
use App\Memory\SubjectResolver;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class LinkRepository implements Classified, Tool
{
    public function __construct(
        private RepositoryFinder $repositories,
        private SubjectResolver $subjects,
        private Actions $actions,
    ) {}

    public static function changes(): array
    {
        return [ActionType::RepositoryLink];
    }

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
        $repository = $this->repositories->repository($input['repository']);

        if (is_string($repository)) {
            return $repository;
        }

        return $this->actions->once(ActionType::RepositoryLink, ['link_repository', $repository->id, $input], function () use ($repository, $input): Change|string {
            if ($input['unlink'] ?? false) {
                $was = $repository->project;

                if ($was === null) {
                    return "{$repository->displayName()} wasn't in a project.";
                }

                $repository->update(['project_id' => null]);

                return new Change(
                    message: "{$repository->displayName()} is no longer part of {$was->name}.",
                    summary: "Took {$repository->displayName()} out of {$was->name}",
                    payload: ['repository_id' => $repository->id, 'project_id' => null, 'was_project_id' => $was->id],
                    repository: $repository,
                );
            }

            $project = $this->subjects->project($input['project']);

            if ($project === null) {
                return "There is no project called \"{$input['project']}\". Propose it with propose_project (naming the repo), or use update_project if Josh has already said to track it.";
            }

            if ($repository->project_id === $project->id) {
                return "{$repository->displayName()} is already part of {$project->name}. Nothing changed.";
            }

            $repository->update(['project_id' => $project->id]);

            return new Change(
                message: "{$repository->displayName()} is now part of {$project->name} ({$project->status->value}).",
                summary: "Made {$repository->displayName()} part of {$project->name}",
                payload: ['repository_id' => $repository->id, 'project_id' => $project->id],
                repository: $repository,
            );
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'repository' => $schema->string()->description('The repo\'s name, or owner/name when two accounts have one of that name.')->required(),
            'project' => $schema->string()->description('The project\'s name. Not needed with unlink.'),
            'unlink' => $schema->boolean()->description('True to take the repo out of its project.'),
        ];
    }
}
