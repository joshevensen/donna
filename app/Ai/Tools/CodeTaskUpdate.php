<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Actions\Change;
use App\Ai\Contracts\Classified;
use App\Ai\Tools\Concerns\FindsCodeTasks;
use App\Code\Tasks\CodeTasks;
use App\Code\Tasks\Dependencies;
use App\Code\Tasks\Refused;
use App\Enums\ActionType;
use App\Enums\CodeTaskRisk;
use App\Enums\CodeTaskStatus;
use App\Enums\CodeTaskTier;
use App\Enums\FileRole;
use App\Files\FileIntake;
use App\Files\FileLibrary;
use App\Models\CodeTask;
use App\Models\Message;
use BackedEnum;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Changes a Code Task's details: title, tier, risk, dependencies, place in
 * the queue; starts its spec; or drops it. Inside Donna only. What the run
 * builds from is locked like the spec: changing it on a ready task sends it
 * back to draft, and it is refused while a run holds the task.
 */
class CodeTaskUpdate implements Classified, Tool
{
    use FindsCodeTasks;

    /**
     * @param  Message  $reply  The reply being written; a new spec's card goes under it.
     */
    public function __construct(
        private Message $reply,
        private CodeTasks $tasks,
        private Dependencies $dependencies,
        private FileIntake $intake,
        private FileLibrary $library,
        private Actions $actions,
    ) {}

    public static function changes(): array
    {
        return [ActionType::CodeTaskUpdate];
    }

    public function name(): string
    {
        return 'code_task_update';
    }

    public function description(): string
    {
        return 'Change a Code Task: its title, tier or risk, what it depends on, its place in the queue ("do the import first"), '
            .'start the spec of an idea (start_spec), or drop it when Josh says he isn\'t doing it. Edit an existing spec with edit_file instead. '
            .'Changing the title, tier or risk of a ready task sends it back to draft, so Josh says ready again; while a run holds it, that is refused. '
            .'A dependency that would make two tasks wait on each other is refused. Dropping a task leaves the ones that depend on it waiting: tell Josh.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate([
            'task' => ['required', 'integer'],
            'title' => ['nullable', 'string', 'max:200'],
            'tier' => ['nullable', Rule::enum(CodeTaskTier::class)],
            'risk' => ['nullable', Rule::enum(CodeTaskRisk::class)],
            'position' => ['nullable', 'integer', 'min:1'],
            'add_dependencies' => ['nullable', 'array', 'max:20'],
            'add_dependencies.*' => ['integer'],
            'remove_dependencies' => ['nullable', 'array', 'max:20'],
            'remove_dependencies.*' => ['integer'],
            'start_spec' => ['nullable', 'string', 'max:200000', 'not_regex:/\x00/'],
            'drop' => ['nullable', 'boolean'],
        ]);

        $task = $this->codeTask($input['task']);

        if (is_string($task)) {
            return $task;
        }

        try {
            return $this->actions->once(ActionType::CodeTaskUpdate, ['code_task_update', $input], fn (): Change|string => $this->update($task, $input));
        } catch (Refused $refused) {
            return $refused->getMessage().' Nothing was changed.';
        }
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws Refused
     */
    private function update(CodeTask $task, array $input): Change|string
    {
        return DB::transaction(function () use ($input, $task): Change|string {
            $task = CodeTask::query()->with(['repository', 'specFile'])->lockForUpdate()->findOrFail($task->id);
            $done = [];

            if ($task->status->isFinished()) {
                return "{$task->label()} is {$task->status->value}. Nothing was changed.";
            }

            if ($input['drop'] ?? false) {
                $dependents = $task->dependents()->unfinished()->get();
                $this->tasks->move($task, CodeTaskStatus::Dropped, 'dropped by Josh');

                return new Change(
                    message: "Dropped {$task->label()}."
                        .($dependents->isEmpty() ? '' : ' '.$dependents->map->label()->implode(', ').' depend'.($dependents->count() === 1 ? 's' : '')
                            .' on it, and now wait on a dropped task: tell Josh, so he can remove the dependency or drop them too.'),
                    summary: "Dropped {$task->label()} \"{$task->title}\"",
                    payload: ['code_task_id' => $task->id, 'dropped' => true],
                    repository: $task->repository,
                );
            }

            $details = array_filter([
                'title' => isset($input['title']) ? Str::squish($input['title']) : null,
                'tier' => $input['tier'] ?? null,
                'risk' => $input['risk'] ?? null,
            ], fn (?string $value): bool => $value !== null);

            $changed = array_filter($details, fn (string $value, string $key): bool => $value !== ($task->{$key} instanceof BackedEnum ? $task->{$key}->value : $task->{$key}), ARRAY_FILTER_USE_BOTH);

            if ($changed !== []) {
                if ($task->status->isHeldByARun()) {
                    return "{$task->label()} is {$task->status->value} and a run holds it, so its title, tier and risk are locked. Nothing was changed. Josh stops it first.";
                }

                $task->update($changed);
                $done[] = 'set '.implode(', ', array_map(fn (string $key, string $value): string => "{$key} to {$value}", array_keys($changed), $changed));

                if ($task->status === CodeTaskStatus::Ready) {
                    $this->tasks->move($task, CodeTaskStatus::Draft, 'its details changed, so it waits for Josh to say ready again');
                    $done[] = 'moved it back to draft (Josh says ready again)';
                }
            }

            foreach ($input['add_dependencies'] ?? [] as $id) {
                $on = CodeTask::query()->find($id);
                $refusal = $on === null ? "There is no Task {$id}." : $this->dependencies->add($task, $on);

                if ($refusal !== null) {
                    throw new Refused($refusal);
                }

                $done[] = "made it wait on {$on->label()}";
            }

            foreach ($input['remove_dependencies'] ?? [] as $id) {
                $on = CodeTask::query()->find($id);

                if ($on !== null) {
                    $this->dependencies->remove($task, $on);
                    $done[] = "took away its wait on {$on->label()}";
                }
            }

            if (filled($input['start_spec'] ?? null)) {
                if ($task->spec_file_id !== null) {
                    throw new Refused("{$task->label()} already has a spec, file #{$task->spec_file_id}. Edit it with edit_file.");
                }

                $file = $this->intake->write("task-{$task->id}-".Str::slug(Str::limit($task->title, 60, '')).'.md', $input['start_spec'], $this->reply);
                $task->update(['spec_file_id' => $file->id]);
                $this->library->touch($file, $this->reply, FileRole::Created);
                $done[] = "started its spec, file #{$file->id}";

                if ($task->status === CodeTaskStatus::Idea) {
                    $this->tasks->move($task, CodeTaskStatus::Draft, 'its spec was started');
                }
            }

            if (isset($input['position'])) {
                $this->tasks->place($task, $input['position']);
                $done[] = "put it at position {$task->position}";
            }

            if ($done === []) {
                return "That leaves {$task->label()} as it is. Nothing changed.";
            }

            // A dependency taken away, or a new place, can make something startable.
            $this->tasks->queueChanged();

            return new Change(
                message: "{$task->label()}: ".implode('; ', $done).'.',
                summary: "{$task->label()} \"{$task->title}\": ".implode('; ', $done),
                payload: ['code_task_id' => $task->id, 'changes' => array_diff_key($input, ['task' => true, 'start_spec' => true])],
                repository: $task->repository,
            );
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->integer()->description('The task\'s number.')->required(),
            'title' => $schema->string(),
            'tier' => $schema->string()->enum(CodeTaskTier::class),
            'risk' => $schema->string()->enum(CodeTaskRisk::class),
            'position' => $schema->integer()->description('Its place in the queue, 1 being first.'),
            'add_dependencies' => $schema->array()->items($schema->integer())->description('Tasks that must be merged before this one starts.'),
            'remove_dependencies' => $schema->array()->items($schema->integer()),
            'start_spec' => $schema->string()->description('The first spec, for a task that has none yet, as markdown.'),
            'drop' => $schema->boolean()->description('True when Josh says he isn\'t doing it.'),
        ];
    }
}
