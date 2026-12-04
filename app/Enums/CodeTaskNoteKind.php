<?php

namespace App\Enums;

/**
 * Something about the queue Josh hasn't been told yet.
 */
enum CodeTaskNoteKind: string
{
    case Review = 'review';
    case CiFailing = 'ci_failing';
    case Commented = 'commented';
    case Question = 'question';
    case PullRequestClosed = 'pull_request_closed';
    case Done = 'done';
    case Stalled = 'stalled';
    case RunsNotStarting = 'runs_not_starting';
    case MockupArrived = 'mockup_arrived';
}
