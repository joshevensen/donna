<?php

namespace App\Enums;

/**
 * Where a synced comment was written: in the conversation, as a review's summary, or on a line of the diff.
 */
enum CommentKind: string
{
    case Conversation = 'conversation';
    case Review = 'review';
    case ReviewComment = 'review_comment';
}
