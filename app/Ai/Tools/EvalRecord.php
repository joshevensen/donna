<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Actions\Change;
use App\Ai\Contracts\EvalTool;
use App\Enums\ActionType;
use App\Enums\EvalCaseStatus;
use App\Enums\EvalChoice;
use App\Enums\EvalKind;
use App\Enums\EvalVerdict;
use App\Evals\Review;
use App\Models\EvalCase;
use App\Models\EvalPair;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class EvalRecord implements EvalTool, Tool
{
    public function __construct(private Actions $actions, private Review $review) {}

    public static function changes(): array
    {
        return [ActionType::EvalReview];
    }

    public function name(): string
    {
        return 'eval_record';
    }

    public function description(): string
    {
        return "Record Josh's answer: his verdict on a case (good, bad or skip, with his note in his words), or his pick on a blind pair (a, b or tie). Only what he said; never your own opinion.";
    }

    public function handle(Request $request): string
    {
        $input = $request->validate([
            'case' => ['nullable', 'integer', 'required_without:pair'],
            'verdict' => ['nullable', 'required_with:case', Rule::enum(EvalVerdict::class)],
            'note' => ['nullable', 'string', 'max:5000'],
            'topics' => ['nullable', 'array'],
            'topics.*' => ['string', 'max:100'],
            'pair' => ['nullable', 'integer', 'required_without:case'],
            'choice' => ['nullable', 'required_with:pair', Rule::enum(EvalChoice::class)],
        ]);

        return isset($input['pair']) ? $this->pick($input) : $this->judge($input);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function judge(array $input): string
    {
        $case = EvalCase::query()->find($input['case']);
        $verdict = EvalVerdict::from($input['verdict']);

        if ($case === null || $case->status === EvalCaseStatus::Retired) {
            return "There is no case {$input['case']} to judge.";
        }

        if ($case->kind === EvalKind::Tagging && $verdict === EvalVerdict::Bad && ! isset($input['topics'])) {
            return 'A bad tagging needs the topics it should have had: ask Josh (none is an answer, an empty list).';
        }

        return $this->actions->once(ActionType::EvalReview, ['eval_record', $input], function () use ($case, $verdict, $input): Change {
            $this->review->judge($case, $verdict, $input['note'] ?? null, $input['topics'] ?? null);

            return new Change(
                message: $verdict === EvalVerdict::Skipped ? "Case {$case->id} skipped; it stays out of the set." : "Case {$case->id} is in the set as {$verdict->value}.",
                summary: "Judged eval case #{$case->id} {$verdict->value}",
                payload: ['eval_case_id' => $case->id, 'verdict' => $verdict->value],
            );
        });
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function pick(array $input): string
    {
        $pair = EvalPair::query()->waiting()->find($input['pair']);

        if ($pair === null) {
            return "Pair {$input['pair']} isn't waiting for a pick.";
        }

        $choice = EvalChoice::from($input['choice']);

        return $this->actions->once(ActionType::EvalReview, ['eval_record', $input], function () use ($pair, $choice): Change {
            $this->review->pick($pair, $choice);

            return new Change(
                message: "Pick recorded for pair {$pair->id}. Don't say which run wrote which.",
                summary: "Picked {$choice->value} on eval pair #{$pair->id}",
                payload: ['eval_pair_id' => $pair->id, 'choice' => $choice->value],
            );
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'case' => $schema->integer()->description('The case judged.'),
            'verdict' => $schema->string()->enum(['good', 'bad', 'skipped'])->description('His verdict on the case. Skipped keeps it out of the set.'),
            'note' => $schema->string()->description('Why, in his words. Leave out when he gave no reason.'),
            'topics' => $schema->array()->items($schema->string())->description('For a bad tagging: the topics it should have had.'),
            'pair' => $schema->integer()->description('The blind pair picked.'),
            'choice' => $schema->string()->enum(['a', 'b', 'tie'])->description('His pick on the pair.'),
        ];
    }
}
