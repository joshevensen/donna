<?php

namespace App\Ai;

use App\Ai\Contracts\Classified;
use App\Ai\Contracts\EvalTool;
use App\Models\Message;

/**
 * Eval mode: Josh reviews what Donna did, in the one conversation. While it
 * is on she is given the eval tools and the tools that only read, and
 * nothing else: no memory she could write, no file, nothing outside her.
 * Enforced by what she can call, as discussion mode is. Nothing said in it
 * becomes memory, which is the context builder's and the jobs' doing.
 */
class EvalMode
{
    /**
     * The line added to her prompt while the mode is on. What she asks and
     * what is recorded is code; this only says what the mode is for.
     */
    public const string INSTRUCTION = 'Eval mode is on. You and Josh are reviewing your own work for the eval set: candidates you queued, blind pairs, and how runs scored. '
        .'Use the eval tools for every step: take the next item with eval_next or eval_pair_next, show it to Josh as the tool gives it, and record his answer with eval_record. '
        .'Never reveal which side of a pair is which. Nothing said here becomes memory. When he says he is done, call eval_leave.';

    /**
     * Whether a reply was started in eval mode.
     */
    public static function isOn(Message $reply): bool
    {
        return $reply->isEval();
    }

    /**
     * Whether a tool may be given to Donna in eval mode: an eval tool, or one
     * that says it changes nothing. A provider's tool says nothing, and reads
     * from outside, so it isn't given.
     */
    public static function allows(object $tool): bool
    {
        return $tool instanceof EvalTool || ($tool instanceof Classified && $tool::changes() === []);
    }
}
