<?php

namespace App\Actions\Executors;

use App\Actions\Contracts\Executor;
use App\Models\Action;
use LogicException;

/**
 * A kind of action Donna no longer takes: filing issues and changing
 * labels went with Phase 6 (new work is a Code Task). Its rows stay in the
 * log; a card still waiting from before can only be refused.
 */
class Retired implements Executor
{
    public function stale(Action $action): ?string
    {
        return 'Donna no longer files issues or changes labels. Nothing was done.';
    }

    public function execute(Action $action): array
    {
        throw new LogicException("{$action->type->value} is retired and never runs.");
    }

    public function unknown(): string
    {
        return 'Nothing was done.';
    }
}
