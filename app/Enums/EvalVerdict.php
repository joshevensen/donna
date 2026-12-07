<?php

namespace App\Enums;

/**
 * Josh's answer about a case: for a reply, whether it was good; for a
 * topic, whether it was right; for a fact, whether it was worth keeping.
 */
enum EvalVerdict: string
{
    case Good = 'good';
    case Bad = 'bad';

    /** He passed on it: the candidate is retired, never replayed. */
    case Skipped = 'skipped';
}
