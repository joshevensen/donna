<?php

namespace App\Evals\Scorers;

use App\Ai\Agents\ExtractionJudge;
use App\Enums\EvalVerdict;
use App\Evals\Replay;
use App\Evals\Score;
use App\Models\EvalCase;
use App\Models\EvalRun;
use Illuminate\Support\Collection;

/**
 * The cases from one day's extraction share one replay, and one judge call
 * says which of their facts it wrote again. Then code counts: a fact Josh
 * accepted scores 1 if it was written again, one he rejected scores 1 if
 * it wasn't.
 */
class ExtractionScorer
{
    /**
     * @param  Collection<int, EvalCase>  $cases
     * @return array<int, Score> By case id.
     */
    public function score(Collection $cases, EvalRun $run, Replay $replay): array
    {
        $answer = $replay->structured();

        if ($answer === null) {
            return $cases->mapWithKeys(fn (EvalCase $case): array => [$case->id => new Score(0.0, ['error' => 'The answer was not JSON.'])])->all();
        }

        $written = collect([...($answer['facts'] ?? []), ...($answer['supersessions'] ?? [])])
            ->pluck('statement')
            ->filter(is_string(...))
            ->values();

        $labeled = $cases->values();

        $matched = $written->isEmpty() ? collect() : collect(
            ExtractionJudge::make(run: $run)->prompt($this->prompt($written, $labeled))['matches'] ?? [],
        )->filter(fn (mixed $match): bool => is_array($match) && ($match['matched'] ?? false) === true)->pluck('number')->all();

        return $labeled->mapWithKeys(function (EvalCase $case, int $index) use ($matched): array {
            $wasWritten = in_array($index + 1, $matched, true);
            $right = $wasWritten === ($case->verdict !== EvalVerdict::Bad);

            return [$case->id => new Score($right ? 1.0 : 0.0, ['written_again' => $wasWritten])];
        })->all();
    }

    /**
     * @param  Collection<int, string>  $written
     * @param  Collection<int, EvalCase>  $labeled
     */
    private function prompt(Collection $written, Collection $labeled): string
    {
        return "The new extraction's facts:\n<facts>\n"
            .$written->map(fn (string $statement): string => "- {$statement}")->implode("\n")
            ."\n</facts>\n\nThe labeled facts:\n<labeled>\n"
            .$labeled->map(fn (EvalCase $case, int $index): string => ($index + 1).'. '.($case->original_output['statement'] ?? ''))->implode("\n")
            ."\n</labeled>";
    }
}
