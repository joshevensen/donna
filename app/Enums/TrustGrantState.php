<?php

namespace App\Enums;

/**
 * Where an offer of trust stands. Only `Granted` lets anything run without a tap.
 */
enum TrustGrantState: string
{
    case Offered = 'offered';
    case Granted = 'granted';
    case Declined = 'declined';
    case Revoked = 'revoked';

    /**
     * At most one row per action type and repo is live at a time.
     */
    public function isLive(): bool
    {
        return $this === self::Offered || $this === self::Granted;
    }
}
