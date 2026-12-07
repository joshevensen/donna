<?php

namespace App\Enums;

enum EvalResultStatus: string
{
    case Complete = 'complete';

    /** The replay or its scoring failed. Counted in the report, never hidden. */
    case Failed = 'failed';
}
