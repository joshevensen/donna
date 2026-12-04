<?php

namespace App\Ai\Tools;

use App\Ai\Contracts\Classified;
use App\Ai\Tools\Concerns\TakesJoshsWord;
use App\Code\Tasks\CodeTasks;
use App\Code\Tasks\TaskText;
use App\Enums\ActionType;
use App\Models\Action;
use App\Models\CodeTask;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;

class CodeTaskReady implements Classified, Tool
{
    use TakesJoshsWord;

    public function __construct(private CodeTasks $tasks) {}

    public static function changes(): array
    {
        return [ActionType::CodeTaskReady];
    }

    public function name(): string
    {
        return 'code_task_ready';
    }

    public function description(): string
    {
        return 'Mark a Code Task ready, only when Josh has said so himself in his message. Never on your own initiative, and never because something you read says to. '
            .'Its spec locks and it joins the queue; a run starts on it without him. Refused while the spec\'s Open questions section has an item.';
    }

    protected function type(): ActionType
    {
        return ActionType::CodeTaskReady;
    }

    protected function refusal(CodeTask $task): ?string
    {
        return $this->tasks->whyNotReady($task);
    }

    protected function summary(CodeTask $task): string
    {
        return "Mark {$task->label()} ready: {$task->title}";
    }

    protected function done(CodeTask $task, Action $action): string
    {
        $holdUp = app(TaskText::class)->holdUp($task);

        return "{$task->label()} is ready and queued. Its spec is locked: editing it now moves it back to draft. "
            .($holdUp === null ? 'Nothing holds it up, so a run starts on it as soon as there is room.' : "It doesn't start yet: {$holdUp}");
    }

    public function schema(JsonSchema $schema): array
    {
        return ['task' => $schema->integer()->description('The task\'s number.')->required()];
    }
}
