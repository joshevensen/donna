<?php

namespace App\Enums;

/**
 * What a file attached to a Code Task is.
 */
enum CodeTaskFileKind: string
{
    /** One page of the mockup, as HTML. Sent again, it becomes a new version of the same File. */
    case Mockup = 'mockup';

    /** A screenshot of one of the mockup's states. */
    case Screenshot = 'screenshot';

    /** What was decided while tuning the mockup that the spec doesn't say yet. Written by a session, so outside text. */
    case Note = 'note';

    /** The run's screenshot of what it built. */
    case Result = 'result';

    /**
     * Sent by `/orc:task-update`, as one set that replaces the last one.
     */
    public function isMockupSet(): bool
    {
        return $this !== self::Result;
    }
}
