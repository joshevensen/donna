<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Actions\Change;
use App\Ai\Contracts\EvalTool;
use App\Enums\ActionType;
use App\Enums\EvalCaseStatus;
use App\Models\EvalCase;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class EvalRetire implements EvalTool, Tool
{
    public function __construct(private Actions $actions) {}

    public static function changes(): array
    {
        return [ActionType::EvalCase];
    }

    public function name(): string
    {
        return 'eval_retire';
    }

    public function description(): string
    {
        return 'Take a case out of the eval set when Josh says it no longer fits. Its past results stay.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate(['case' => ['required', 'integer']]);

        $case = EvalCase::query()->find($input['case']);

        if ($case === null || $case->status === EvalCaseStatus::Retired) {
            return "There is no case {$input['case']} in the set.";
        }

        return $this->actions->once(ActionType::EvalCase, ['eval_retire', $case->id], function () use ($case): Change {
            $case->update(['status' => EvalCaseStatus::Retired]);

            return new Change(
                message: "Case {$case->id} is retired.",
                summary: "Retired eval case #{$case->id}",
                payload: ['eval_case_id' => $case->id],
            );
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'case' => $schema->integer()->description('The case to retire.')->required(),
        ];
    }
}
