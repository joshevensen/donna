<?php

namespace App\Enums;

/**
 * An issue is open or closed. Orc reads and writes no labels, so there is no status beyond that.
 */
enum IssueState: string
{
    case Open = 'open';
    case Closed = 'closed';
}
