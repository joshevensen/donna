<?php

namespace App\Ai\Tools;

use App\Ai\Contracts\Classified;
use App\Code\Tasks\Queue;
use App\Code\Tasks\TaskText;
use App\Enums\CodeTaskStatus;
use App\Models\CodeTask;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * "What's next?" and "what are you working on?": the queue as code works
 * it out. Reads Donna's own rows only.
 */
class CodeTaskList implements Classified, Tool
{
    public function __construct(private Queue $queue, private TaskText $text) {}

    public static function changes(): array
    {
        return [];
    }

    public function name(): string
    {
        return 'code_tasks';
    }

    public function description(): string
    {
        return 'The Code Task queue: what is building, what waits on Josh (a question, a stop, a review), what is next and what holds the rest up '
            .'(a busy repo, a dependency, a dropped dependency), and the drafts and ideas. For "what\'s next?" and "what are you working on?". '
            .'The order and every reason are worked out by code: report them as given.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate(['repository' => ['nullable', 'string', 'max:255'], 'include_finished' => ['nullable', 'boolean']]);

        $tasks = CodeTask::query()
            ->with(['repository', 'pullRequest.checks', 'dependencies'])
            ->when(! ($input['include_finished'] ?? false), fn ($query) => $query->unfinished())
            ->when($input['repository'] ?? null, fn ($query, string $name) => $query->whereHas('repository', fn ($query) => $query->where('name', 'ilike', $name)))
            ->inQueueOrder()
            ->get();

        if ($tasks->isEmpty()) {
            return 'There are no Code Tasks'.(isset($input['repository']) ? " in {$input['repository']}" : '').'.';
        }

        $eligible = $this->queue->eligible()->pluck('id');
        $by = $tasks->groupBy(fn (CodeTask $task): string => $task->status->value);
        $sections = [];

        $section = function (string $heading, iterable $lines) use (&$sections): void {
            $lines = collect($lines)->filter()->values();

            if ($lines->isNotEmpty()) {
                $sections[] = "{$heading}:\n".$lines->map(fn (string $line): string => "- {$line}")->implode("\n");
            }
        };

        $section('Building', $by->get('building', collect())->map(fn (CodeTask $task): string => $this->text->line($task).'. '.$this->text->standing($task)));
        $section('Waiting on Josh', collect([...$by->get('blocked', collect()), ...$by->get('review', collect())])
            ->map(fn (CodeTask $task): string => $this->text->line($task).'. '.$this->text->standing($task)));

        $queued = $tasks->filter(fn (CodeTask $task): bool => $task->status->isQueued())
            ->sortBy(fn (CodeTask $task): array => [$eligible->search($task->id) === false ? 1 : 0, $eligible->search($task->id), $task->position, $task->id]);

        $section('Queued (in the order runs take them; the first is next)', $queued->map(function (CodeTask $task) use ($eligible): string {
            $holdUp = $eligible->contains($task->id) ? null : $this->text->holdUp($task);

            return $this->text->line($task).'. '.($task->status === CodeTaskStatus::Revise ? $this->text->standing($task).' ' : '')
                .($holdUp ?? ($task->fired_at !== null ? 'A run was started for it at '.$task->fired_at->timezone(config('donna.timezone'))->format('g:i A').' and hasn\'t claimed it yet.' : 'Starts when a run is free.'));
        }));

        $section('Drafts', $by->get('draft', collect())->map(fn (CodeTask $task): string => $this->text->line($task).($task->spec_file_id ? ", spec file #{$task->spec_file_id}" : '')));
        $section('Ideas', $by->get('idea', collect())->map(fn (CodeTask $task): string => $this->text->line($task)));
        $section('Finished', collect([...$by->get('done', collect()), ...$by->get('dropped', collect())])->map(fn (CodeTask $task): string => $this->text->line($task)));

        $limit = config('donna.code.runs');

        return "Up to {$limit} ".($limit === 1 ? 'run builds' : 'runs build').' at once, one task per repo.'."\n\n".implode("\n\n", $sections);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'repository' => $schema->string()->description('Only this repo\'s tasks.'),
            'include_finished' => $schema->boolean()->description('Also list done and dropped tasks.'),
        ];
    }
}
