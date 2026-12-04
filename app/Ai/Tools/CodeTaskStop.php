<?php

namespace App\Ai\Tools;

use App\Ai\Contracts\Classified;
use App\Ai\Tools\Concerns\TakesJoshsWord;
use App\Code\Tasks\CodeTasks;
use App\Enums\ActionType;
use App\Models\Action;
use App\Models\CodeTask;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;

class CodeTaskStop implements Classified, Tool
{
    use TakesJoshsWord;

    public function __construct(private CodeTasks $tasks) {}

    public static function changes(): array
    {
        return [ActionType::CodeTaskStop];
    }

    public function name(): string
    {
        return 'code_task_stop';
    }

    public function description(): string
    {
        return 'Stop the run building a Code Task, only when Josh has said so himself (a stalled run, or he changed his mind). '
            .'The task leaves building and waits for his go; the run is refused from its next call to you.';
    }

    protected function type(): ActionType
    {
        return ActionType::CodeTaskStop;
    }

    protected function refusal(CodeTask $task): ?string
    {
        return $this->tasks->whyNotStop($task);
    }

    protected function summary(CodeTask $task): string
    {
        return "Stop {$task->label()}'s run: {$task->title}";
    }

    protected function done(CodeTask $task, Action $action): string
    {
        return "Stopped: {$task->label()} is blocked and waits for Josh's go. The run is refused from its next call."
            .($task->session_url ? " Its session ({$task->session_url}) may still be running on Anthropic's side until it notices; Josh can stop it there too." : '');
    }

    public function schema(JsonSchema $schema): array
    {
        return ['task' => $schema->integer()->description('The task\'s number.')->required()];
    }
}
