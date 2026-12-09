<?php

namespace App\Enums;

/**
 * Whether a model may be tried for a capability. Proposed by one model call
 * when the model appears; only Josh approves or rejects it.
 */
enum CapabilityFit: string
{
    case Proposed = 'proposed';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
