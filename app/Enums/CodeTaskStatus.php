<?php

namespace App\Enums;

/**
 * Where a Code Task is: idea → draft → ready → building → review → done,
 * with blocked, revise and dropped.
 */
enum CodeTaskStatus: string
{
    /** A line, no spec. */
    case Idea = 'idea';

    /** The spec is being written. */
    case Draft = 'draft';

    /** Locked and queued. Josh's word only. */
    case Ready = 'ready';

    /** A run has claimed it. */
    case Building = 'building';

    /** The run asked a question and stopped, Josh stopped it, or its PR was closed. */
    case Blocked = 'blocked';

    /** The PR is ready and CI is green. */
    case Review = 'review';

    /** Josh said go on his review comments. Josh's word only. */
    case Revise = 'revise';

    /** The PR merged. */
    case Done = 'done';

    /** Not doing it. */
    case Dropped = 'dropped';

    /**
     * Whether the queue may hand it to a run.
     */
    public function isQueued(): bool
    {
        return $this === self::Ready || $this === self::Revise;
    }

    /**
     * Whether a run holds it: its spec is locked and Josh stops it first or comments on the PR.
     */
    public function isHeldByARun(): bool
    {
        return in_array($this, [self::Building, self::Review, self::Revise], true);
    }

    public function isFinished(): bool
    {
        return $this === self::Done || $this === self::Dropped;
    }

    /**
     * Whether its spec can be edited: freely while it is being written or waits on an answer.
     */
    public function specIsOpen(): bool
    {
        return in_array($this, [self::Idea, self::Draft, self::Blocked], true);
    }

    /**
     * @return list<self>
     */
    public static function unfinished(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status): bool => ! $status->isFinished()));
    }
}
