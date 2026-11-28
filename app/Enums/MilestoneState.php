<?php

namespace App\Enums;

/**
 * A milestone is open or closed.
 */
enum MilestoneState: string
{
    case Open = 'open';
    case Closed = 'closed';
}
