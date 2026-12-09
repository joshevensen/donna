<?php

namespace App\Enums;

enum CostPurpose: string
{
    case Reply = 'reply';
    case Tagging = 'tagging';
    case Extraction = 'extraction';
    case Embedding = 'embedding';

    /** A Claude Code run building a Code Task: no tokens or dollars, only its time. */
    case CodeRun = 'code_run';

    /** A replay of an eval case, or the judge scoring one. Triggered by the Eval Run. */
    case Eval = 'eval';

    /** Proposing where a new model could be tried. Triggered by the model. */
    case Catalog = 'catalog';
}
