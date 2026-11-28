<?php

namespace App\Enums;

/**
 * A pull request is open, closed without merging, or merged.
 */
enum PullRequestState: string
{
    case Open = 'open';
    case Closed = 'closed';
    case Merged = 'merged';
}
