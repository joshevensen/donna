<?php

namespace App\Enums;

/**
 * Something Josh hasn't been told yet: about the queue, or (with no Code
 * Task) about the models Donna runs on.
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

    /** A new model in Anthropic's list, with where it might be tried. */
    case ModelNew = 'model_new';

    /** A model Donna uses was deprecated or retired. */
    case ModelLeaving = 'model_leaving';
}
