<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Actions\Change;
use App\Ai\Contracts\Classified;
use App\Code\RepositoryFinder;
use App\Code\Tasks\CodeTasks;
use App\Code\Tasks\Dependencies;
use App\Enums\ActionType;
use App\Enums\CodeTaskRisk;
use App\Enums\CodeTaskStatus;
use App\Enums\CodeTaskTier;
use App\Enums\FileRole;
use App\Files\FileIntake;
use App\Files\FileLibrary;
use App\Models\CodeTask;
use App\Models\Message;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Adds a Code Task to the queue's list: an idea, or a draft with a spec.
 * Inside Donna only. It is never ready: only Josh's word does that.
 */
class CodeTaskCreate implements Classified, Tool
{
    /**
     * @param  Message  $reply  The reply being written; a new spec's card goes under it.
     */
    public function __construct(
        private Message $reply,
        private RepositoryFinder $repositories,
        private CodeTasks $tasks,
        private Dependencies $dependencies,
        private FileIntake $intake,
        private FileLibrary $library,
        private Actions $actions,
    ) {}

    public static function changes(): array
    {
        return [ActionType::CodeTaskCreate];
    }

    public function name(): string
    {
        return 'code_task_create';
    }

    public function description(): string
    {
        return 'Add a Code Task: one unit of code work in one repo, for Claude Code to build once Josh marks it ready. '
            .'Without a spec it is an idea (a line); with one it is a draft. Propose a tier (trivial, normal, ui, exploratory) and say so; Josh overrides it. '
            .'Risk is money or auth for checkout, payments, Square or sign-in paths. Work across repos is one task per repo, linked with depends_on. '
            .'The spec is markdown in these sections: Goal, Why, Decisions (Orc\'s table), Acceptance criteria (AC-1, AC-2…), UI (ui tier), Out of scope, Needs human check, Open questions. '
            .'Only spec the next few tasks; the rest stay ideas. You can never mark a task ready: only Josh can.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate([
            'repository' => ['required', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:200'],
            'tier' => ['required', Rule::enum(CodeTaskTier::class)],
            'risk' => ['nullable', Rule::enum(CodeTaskRisk::class)],
            'spec' => ['nullable', 'string', 'max:200000', 'not_regex:/\x00/'],
            'depends_on' => ['nullable', 'array', 'max:20'],
            'depends_on.*' => ['integer'],
            'position' => ['nullable', 'integer', 'min:1'],
        ]);

        $repository = $this->repositories->one($input['repository']);

        if (is_string($repository)) {
            return $repository;
        }

        // A task's repository belongs to its project.
        if ($repository->project_id === null) {
            return "{$repository->displayName()} isn't part of a project yet, and a Code Task's repo has to be. Link it with link_repository first (ask Josh which project), then add the task.";
        }

        if (! $repository->isActive()) {
            return "{$repository->displayName()} is archived or out of reach, so nothing can be built there.";
        }

        $dependsOn = CodeTask::query()->whereKey($input['depends_on'] ?? [])->get();
        $missing = array_diff($input['depends_on'] ?? [], $dependsOn->modelKeys());

        if ($missing !== []) {
            return 'There is no Task '.implode(' or Task ', $missing).'. Nothing was added.';
        }

        $title = Str::squish($input['title']);

        return $this->actions->once(ActionType::CodeTaskCreate, ['code_task_create', $repository->id, $input], function () use ($input, $repository, $title, $dependsOn): Change {
            $spec = filled($input['spec'] ?? null) ? $input['spec'] : null;

            $task = CodeTask::create([
                'project_id' => $repository->project_id,
                'repository_id' => $repository->id,
                'title' => $title,
                'tier' => $input['tier'],
                'risk' => $input['risk'] ?? CodeTaskRisk::Normal,
                'status' => $spec === null ? CodeTaskStatus::Idea : CodeTaskStatus::Draft,
                'position' => $this->tasks->lastPosition(),
                'status_changed_at' => now(),
            ]);

            if ($spec !== null) {
                $file = $this->intake->write("task-{$task->id}-".Str::slug(Str::limit($title, 60, '')).'.md', $spec, $this->reply);
                $task->update(['spec_file_id' => $file->id]);
                $this->library->touch($file, $this->reply, FileRole::Created);
            }

            foreach ($dependsOn as $dependency) {
                $this->dependencies->add($task, $dependency);
            }

            if (isset($input['position'])) {
                $this->tasks->place($task, $input['position']);
            }

            return new Change(
                message: "Added {$task->label()} \"{$title}\" in {$repository->displayName()} as {$task->status->value} ({$task->tier->value}, position {$task->position})."
                    .($spec === null ? '' : " Its spec is file #{$task->spec_file_id}; edit it with edit_file as the interview goes on.")
                    .' It is not ready: only Josh can say so.',
                summary: "Added {$task->label()} \"{$title}\" in {$repository->displayName()} ({$task->status->value})",
                payload: ['code_task_id' => $task->id, 'spec_file_id' => $task->spec_file_id, 'depends_on' => $dependsOn->modelKeys()],
                repository: $repository,
            );
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'repository' => $schema->string()->description('The repo\'s name, or owner/name.')->required(),
            'title' => $schema->string()->description('A short plain title. The PR will read "Task {number}: {title}".')->required(),
            'tier' => $schema->string()->enum(CodeTaskTier::class)->required(),
            'risk' => $schema->string()->enum(CodeTaskRisk::class)->description('normal unless it touches money or auth.'),
            'spec' => $schema->string()->description('The spec so far, as markdown. Leave out for an idea.'),
            'depends_on' => $schema->array()->items($schema->integer())->description('Numbers of tasks that must be merged before this one starts.'),
            'position' => $schema->integer()->description('Where in the queue, 1 being first. Leave out to add it last.'),
        ];
    }
}
