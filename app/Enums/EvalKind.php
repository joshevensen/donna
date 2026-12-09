<?php

namespace App\Enums;

/**
 * The kinds of Donna's work the eval set tests, each scored on its own:
 * a model can be fine for tagging and wrong for replies.
 */
enum EvalKind: string
{
    case Reply = 'reply';
    case Tagging = 'tagging';
    case Extraction = 'extraction';

    /**
     * The model Donna uses for it now, from the catalog.
     */
    public function currentModel(): string
    {
        return Capability::from($this->value)->model()->model_id;
    }
}
