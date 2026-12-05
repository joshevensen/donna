<?php

namespace App\Enums;

/**
 * How much spec a Code Task needs, and how hard its build run checks it.
 */
enum CodeTaskTier: string
{
    /** A bug fix, a dependency bump, a copy tweak: a title and a sentence or two. */
    case Trivial = 'trivial';

    /** An ordinary feature: goal, decisions, acceptance criteria, out of scope. */
    case Normal = 'normal';

    /** Anything with meaningful screens: the full spec plus the approved mockup. */
    case Ui = 'ui';

    /** Josh won't know what he wants until he sees it: never queued until it becomes another tier. */
    case Exploratory = 'exploratory';
}
