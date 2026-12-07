<?php

namespace App\Ai\Tools;

use App\Ai\Contracts\EvalTool;
use App\Enums\EvalCaseStatus;
use App\Enums\EvalKind;
use App\Enums\EvalSignal;
use App\Evals\Review;
use App\Models\EvalCase;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class EvalNext implements EvalTool, Tool
{
    public function __construct(private Review $review) {}

    public static function changes(): array
    {
        return [];
    }

    public function name(): string
    {
        return 'eval_next';
    }

    public function description(): string
    {
        return 'The next candidate for the eval set, in the order code chose, or one case by its number (the report names cases that moved). Show it to Josh plainly and ask for his verdict.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate(['case' => ['nullable', 'integer']]);

        $case = isset($input['case'])
            ? EvalCase::query()->with(['message.inReplyTo', 'message.reply', 'fact.sourceMessage', 'fact.supersededBy'])->find($input['case'])
            : $this->review->nextCase();

        if ($case === null) {
            return isset($input['case']) ? "There is no case {$input['case']}." : 'No candidates are waiting. Offer the blind pairs (eval_pair_next) if there are any.';
        }

        $left = EvalCase::query()->where('status', EvalCaseStatus::Candidate)->whereKeyNot($case->id)->count();

        return implode("\n\n", array_filter([
            "Case {$case->id}: ".$this->what($case).($case->status === EvalCaseStatus::Candidate ? '' : " It is {$case->status->value}".($case->verdict ? ", judged {$case->verdict->value}" : '').'.'),
            $this->material($case),
            $this->ask($case),
            "{$left} more ".($left === 1 ? 'candidate waits' : 'candidates wait').' after this one.',
        ]));
    }

    private function what(EvalCase $case): string
    {
        $why = match ($case->signal) {
            EvalSignal::Correction => 'his next message led you to correct a fact',
            EvalSignal::Rephrase => 'he said nearly the same thing again right after',
            EvalSignal::OddSplit => 'it was split into too many bubbles, or one too short',
            EvalSignal::ContradictedFact => 'a later word superseded it',
            EvalSignal::Sampled => 'it was picked at random',
            EvalSignal::Manual => 'Josh wrote it',
            EvalSignal::Flagged => 'Josh flagged it',
        };

        return match ($case->kind) {
            EvalKind::Reply => "one of your replies, found because {$why}.",
            EvalKind::Tagging => "the topics an exchange was tagged with, found because {$why}.",
            EvalKind::Extraction => "a fact the daily extraction wrote, found because {$why}.",
        };
    }

    private function material(EvalCase $case): string
    {
        return match ($case->kind) {
            EvalKind::Reply => $case->signal === EvalSignal::Manual
                ? "He would say:\n".($case->expected['said'] ?? '')."\n\nA good reply: {$case->note}"
                : "He said:\n".($case->message?->inReplyTo?->body ?? '(gone)')."\n\nYou replied:\n".($case->message?->body ?? $case->original_output['text'] ?? '(gone)'),
            EvalKind::Tagging => "He said:\n".($case->message?->body ?? '(gone)')."\n\nYou replied:\n".($case->message?->reply?->body ?? '(gone)')
                ."\n\nTopics given: ".(implode(', ', $case->original_output['topics'] ?? []) ?: 'none'),
            EvalKind::Extraction => 'The fact: '.($case->original_output['statement'] ?? '')
                ."\n\nFrom what he said:\n".($case->fact?->sourceMessage?->body ?? '(gone)')
                .($case->fact?->supersededBy ? "\n\nLater replaced by: {$case->fact->supersededBy->statement}" : ''),
        };
    }

    private function ask(EvalCase $case): string
    {
        return match ($case->kind) {
            EvalKind::Reply => 'Ask whether it was good or bad, and why. Record it with eval_record, or skip it if it isn\'t worth keeping.',
            EvalKind::Tagging => 'Ask whether the topics were right. If not, ask which they should have been (none is an answer) and pass them as topics. Record it with eval_record.',
            EvalKind::Extraction => 'Ask whether it should have been written: good if it is a true, worth-keeping fact, bad if not. Record it with eval_record.',
        };
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'case' => $schema->integer()->description('A case by its number. Leave out for the next candidate.'),
        ];
    }
}
