<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Actions\Change;
use App\Ai\Contracts\EvalTool;
use App\Enums\ActionType;
use App\Evals\Review;
use App\Models\Person;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class EvalLeave implements EvalTool, Tool
{
    public function __construct(private Actions $actions, private Review $review) {}

    public static function changes(): array
    {
        return [ActionType::EvalMode];
    }

    public function name(): string
    {
        return 'eval_leave';
    }

    public function description(): string
    {
        return 'Turn eval mode off, when Josh says he is done reviewing. His next message is an ordinary one again.';
    }

    public function handle(Request $request): string
    {
        $user = Person::josh()->user;

        if ($user === null || ! $user->eval_mode) {
            return 'Eval mode is already off.';
        }

        return $this->actions->once(ActionType::EvalMode, ['eval_leave'], function () use ($user): Change {
            $this->review->switch($user, false);

            return new Change(message: 'Eval mode is off. Tell Josh in a few words.', summary: 'Left eval mode', payload: ['eval_mode' => false]);
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
