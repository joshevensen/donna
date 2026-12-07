<?php

namespace App\Enums;

enum EvalCaseStatus: string
{
    /** Found by code, waiting for Josh's verdict in eval mode. Never replayed. */
    case Candidate = 'candidate';

    /** In the set: replayed on every run. */
    case Active = 'active';

    /** Out of the set: skipped in review, or no longer applies. Kept, never replayed. */
    case Retired = 'retired';
}
