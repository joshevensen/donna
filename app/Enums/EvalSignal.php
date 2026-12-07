<?php

namespace App\Enums;

/**
 * Why a case is in the set: what code noticed, or that Josh put it there.
 * The order of the cases is the order candidates are kept in when there
 * are more than a week's cap.
 */
enum EvalSignal: string
{
    /** Josh's next message led her to correct a fact. */
    case Correction = 'correction';

    /** Josh said nearly the same thing again right after her reply. */
    case Rephrase = 'rephrase';

    /** An extracted fact was later superseded. */
    case ContradictedFact = 'contradicted_fact';

    /** A reply split into too many bubbles, or into one too short to stand alone. */
    case OddSplit = 'odd_split';

    /** A random tagging or extraction output, so a miss nobody noticed can still show. */
    case Sampled = 'sampled';

    /** Written by Josh in eval mode: a personality or boundary case. */
    case Manual = 'manual';

    /** A reply Josh flagged good or bad (`flag_reply`). */
    case Flagged = 'flagged';

    /**
     * Higher is kept first when candidates are over the cap.
     */
    public function rank(): int
    {
        return count(self::cases()) - array_search($this, self::cases(), true);
    }
}
