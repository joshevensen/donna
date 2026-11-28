<?php

namespace App\Enums;

/**
 * Whether an integration's sync is working. Failing means a sync gave up; the next good one clears it.
 */
enum IntegrationStatus: string
{
    case Connected = 'connected';
    case Failing = 'failing';
}
