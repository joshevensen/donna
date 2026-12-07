<?php

namespace App\Enums;

/**
 * How much of Josh's say an action needs before it runs.
 */
enum ActionTier: string
{
    /** Inside Donna's own records and reversible: runs at once. */
    case Internal = 'internal';

    /** Permanent, or a change to who Donna is, done on Josh's word: runs at once unless the reply read outside text. */
    case Permanent = 'permanent';

    /** Outside Donna: waits for a tap until trust is earned where it happens. */
    case External = 'external';

    /** Trust itself: loosening waits for a tap, tightening runs at once. */
    case Trust = 'trust';

    /** Spends real money on Donna's own account: waits for a tap every time, and is never offered for trust. */
    case Spending = 'spending';
}
