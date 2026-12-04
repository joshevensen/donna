<?php

namespace App\Ai\Tools;

use App\Ai\Contracts\Classified;
use App\Ai\Tools\Concerns\TakesJoshsWord;
use App\Code\Tasks\CodeTasks;
use App\Enums\ActionType;
use App\Enums\CodeTaskStatus;
use App\Models\Action;
use App\Models\CodeTask;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;

class CodeTaskGo implements Classified, Tool
{
    use TakesJoshsWord;

    public function __construct(private CodeTasks $tasks) {}

    public static function changes(): array
    {
        return [ActionType::CodeTaskGo];
    }

    public function name(): string
    {
        return 'code_task_go';
    }

    public function description(): string
    {
        return 'Josh\'s go on a Code Task, only when he has said it himself: a blocked task (he answered its question, or stopped it) goes back in the queue, '
            .'and a task in review is revised on the same PR from his review comments. Never on your own initiative.';
    }

    protected function type(): ActionType
    {
        return ActionType::CodeTaskGo;
    }

    protected function refusal(CodeTask $task): ?string
    {
        return $this->tasks->whyNoGo($task);
    }

    protected function summary(CodeTask $task): string
    {
        return $task->pullRequest?->isOpen() ? "Revise {$task->label()} from Josh's comments: {$task->title}" : "Queue {$task->label()} again: {$task->title}";
    }

    protected function done(CodeTask $task, Action $action): string
    {
        return $task->status === CodeTaskStatus::Revise
            ? "{$task->label()} is queued to be revised on PR #{$task->pullRequest?->number}, from Josh's comments only."
            : "{$task->label()} is ready again and queued; a run reads its spec fresh.";
    }

    public function schema(JsonSchema $schema): array
    {
        return ['task' => $schema->integer()->description('The task\'s number.')->required()];
    }
}
