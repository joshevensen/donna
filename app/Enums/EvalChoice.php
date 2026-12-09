<?php

namespace App\Enums;

/**
 * Josh's pick on a blind pair.
 */
enum EvalChoice: string
{
    case A = 'a';
    case B = 'b';
    case Tie = 'tie';
}
