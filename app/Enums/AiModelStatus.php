<?php

namespace App\Enums;

/**
 * Where a model in the catalog stands. `proposed` until Josh approves a
 * place for it; `deprecated` and `retired` are Anthropic's word, from the sync.
 */
enum AiModelStatus: string
{
    case Proposed = 'proposed';
    case Active = 'active';
    case Deprecated = 'deprecated';
    case Retired = 'retired';

    /**
     * Anthropic is retiring it, or has: it is never a candidate, and a capability using it is treated as below its floor.
     */
    public function isLeaving(): bool
    {
        return $this === self::Deprecated || $this === self::Retired;
    }
}
