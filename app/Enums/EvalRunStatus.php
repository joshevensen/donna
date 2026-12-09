<?php

namespace App\Enums;

enum EvalRunStatus: string
{
    case Running = 'running';
    case Complete = 'complete';
    case Failed = 'failed';
}
