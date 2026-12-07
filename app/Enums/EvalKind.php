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
     * The `config/donna.php` models entry Donna uses for it now.
     */
    public function currentModel(): string
    {
        return config("donna.models.{$this->value}.model");
    }
}
