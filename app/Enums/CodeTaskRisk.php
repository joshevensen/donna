<?php

namespace App\Enums;

/**
 * A flag apart from the tier: money or auth sends any tier to the build run's Heavy checks.
 */
enum CodeTaskRisk: string
{
    case Normal = 'normal';
    case Money = 'money';
    case Auth = 'auth';
}
