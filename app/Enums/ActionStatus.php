<?php

namespace App\Enums;

/**
 * Where one action stands. `Executing` is saved before anything is sent, so
 * an action that was started is never started again.
 */
enum ActionStatus: string
{
    case Pending = 'pending';
    case Executing = 'executing';
    case Executed = 'executed';
    case Failed = 'failed';
    case Declined = 'declined';
    case Superseded = 'superseded';

    /**
     * Whether the action is still in play for the reply it came from: an
     * identical one from a retried reply would be a repeat of it.
     */
    public function isLive(): bool
    {
        return in_array($this, [self::Pending, self::Executing, self::Executed], true);
    }
}
