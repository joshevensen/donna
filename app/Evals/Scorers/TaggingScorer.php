<?php

namespace App\Evals\Scorers;

use App\Enums\EvalVerdict;
use App\Evals\Replay;
use App\Evals\Score;
use App\Models\EvalCase;
use App\Models\Topic;

/**
 * Tagging is scored by code: the topics the tagger gave against the ones
 * Josh accepted (the original's when he called it good, his own list when
 * he called it bad), as the overlap of the two sets.
 */
class TaggingScorer
{
    public function score(EvalCase $case, Replay $replay): Score
    {
        $expected = $case->verdict === EvalVerdict::Bad
            ? ($case->expected['topics'] ?? [])
            : ($case->original_output['topics'] ?? []);

        $answer = $replay->structured();

        if ($answer === null) {
            return new Score(0.0, ['expected' => $expected, 'got' => null, 'error' => 'The answer was not JSON.']);
        }

        $got = [
            ...Topic::query()->whereKey($answer['existing_topic_ids'] ?? [])->orderBy('id')->pluck('name')->all(),
            ...array_filter($answer['new_topics'] ?? [], is_string(...)),
        ];

        return new Score(Score::overlap($expected, $got), ['expected' => $expected, 'got' => $got]);
    }
}
