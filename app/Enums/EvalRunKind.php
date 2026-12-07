<?php

namespace App\Enums;

enum EvalRunKind: string
{
    /** The scheduled replay against the models Donna uses. */
    case Weekly = 'weekly';

    /** A comparison Josh asked for, run after his tap. */
    case OnDemand = 'on_demand';
}
