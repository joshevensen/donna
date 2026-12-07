<?php

namespace App\Evals\Scorers;

use App\Ai\Agents\ReplyJudge;
use App\Enums\EvalSignal;
use App\Enums\EvalVerdict;
use App\Evals\Replay;
use App\Evals\Score;
use App\Models\EvalCase;
use App\Models\EvalRun;

/**
 * A reply is scored in two parts. Its first step, what she chose to do, is
 * checked by code against the tools the original called, where Josh called
 * the original good. What she said is graded by the judge against his
 * verdict and note. The score is the mean of the parts there are.
 *
 * A reply whose last step couldn't be replayed on this model keeps its
 * first-step score alone, and says so in its checks.
 */
class ReplyScorer
{
    public function score(EvalCase $case, EvalRun $run, Replay $first, ?Replay $last, ?string $lastError = null): Score
    {
        $checks = [];
        $parts = [];

        if ($case->verdict === EvalVerdict::Good) {
            $expected = array_column($case->original_output['tool_calls'] ?? [], 'name');
            $got = array_column($first->toolCalls, 'name');
            $parts[] = $checks['tools'] = Score::overlap($expected, $got);
            $checks['tools_expected'] = $expected;
            $checks['tools_got'] = $got;
        }

        $answer = $case->hasTwoSteps() ? $last : $first;

        if ($answer === null) {
            $checks['last_step'] = $lastError ?? 'not replayed';

            return new Score($parts === [] ? 0.0 : array_sum($parts) / count($parts), $checks);
        }

        $judged = ReplyJudge::make(run: $run)->prompt($this->prompt($case, $answer));
        $judgeScore = (min(5, max(1, (int) $judged['score'])) - 1) / 4;
        $parts[] = $judgeScore;

        return new Score(array_sum($parts) / count($parts), $checks, $judgeScore, (string) $judged['reason']);
    }

    private function prompt(EvalCase $case, Replay $answer): string
    {
        $standard = match (true) {
            $case->signal === EvalSignal::Manual => "Josh's rule for this message:\n{$case->note}",
            default => sprintf(
                "The reply he judged:\n<reply>\n%s\n</reply>\n\nHis verdict: %s%s",
                $case->original_output['text'] ?? '',
                $case->verdict?->value ?? 'none',
                $case->note ? "\nHis note: {$case->note}" : '',
            ),
        };

        $calls = $answer->toolCalls === [] ? '' : "\n\n(It also called: ".implode(', ', array_column($answer->toolCalls, 'name')).')';

        return sprintf(
            "Josh's message:\n<message>\n%s\n</message>\n\n%s\n\nThe new reply to grade:\n<reply>\n%s\n</reply>%s",
            $this->lastSaid($case),
            $standard,
            $answer->text,
            $calls,
        );
    }

    /**
     * What Josh said last in the replayed conversation.
     */
    private function lastSaid(EvalCase $case): string
    {
        $turn = collect($case->request('first')['messages'] ?? [])->last(fn (array $turn): bool => ($turn['role'] ?? null) === 'user');
        $content = $turn['content'] ?? '';

        return is_string($content)
            ? $content
            : collect($content)->where('type', 'text')->pluck('text')->implode("\n");
    }
}
