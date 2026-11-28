<?php

namespace App\Enums;

/**
 * How far one check run or commit status has got.
 */
enum CheckStatus: string
{
    case Queued = 'queued';
    case InProgress = 'in_progress';
    case Completed = 'completed';
}
