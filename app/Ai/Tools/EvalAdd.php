<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Actions\Change;
use App\Ai\Contracts\EvalTool;
use App\Enums\ActionType;
use App\Evals\Review;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class EvalAdd implements EvalTool, Tool
{
    public function __construct(private Actions $actions, private Review $review) {}

    public static function changes(): array
    {
        return [ActionType::EvalCase];
    }

    public function name(): string
    {
        return 'eval_add';
    }

    public function description(): string
    {
        return 'Add a case Josh writes himself, for a personality or boundary he wants kept: a message he might send, and what a good reply does (or never does), in his words.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate([
            'said' => ['required', 'string', 'max:5000'],
            'rule' => ['required', 'string', 'max:5000'],
        ]);

        return $this->actions->once(ActionType::EvalCase, ['eval_add', $input], function () use ($input): Change|string {
            $case = $this->review->add($input['said'], $input['rule']);

            if ($case === null) {
                return 'There is no recent reply of yours to build the case on yet; try again after an ordinary exchange.';
            }

            return new Change(
                message: "Added case {$case->id}; it is replayed from the next run.",
                summary: "Added eval case #{$case->id}",
                payload: ['eval_case_id' => $case->id],
            );
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'said' => $schema->string()->description('The message Josh might send.')->required(),
            'rule' => $schema->string()->description('What a good reply to it does or never does, in his words.')->required(),
        ];
    }
}
