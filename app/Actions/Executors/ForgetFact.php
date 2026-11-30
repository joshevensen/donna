<?php

namespace App\Actions\Executors;

use App\Actions\Contracts\Executor;
use App\Memory\FactWriter;
use App\Models\Action;
use App\Models\Fact;

/**
 * Forgets a fact for good: it and every earlier version of it. On Josh's
 * word this runs at once; when the reply read text from outside, it is his
 * tap that runs it. The log keeps the fact's number and never its words:
 * remembering what was forgotten would defeat it.
 */
class ForgetFact implements Executor
{
    public function __construct(private FactWriter $facts) {}

    public function stale(Action $action): ?string
    {
        return Fact::query()->whereKey($action->payload['fact_id'])->exists()
            ? null
            : "Fact #{$action->payload['fact_id']} is already gone.";
    }

    public function execute(Action $action): array
    {
        $fact = Fact::query()->findOrFail($action->payload['fact_id']);

        return ['forgotten' => $this->facts->forget($fact)];
    }

    public function unknown(): string
    {
        return 'Something went wrong while forgetting it. Ask what I know to check whether it is gone.';
    }
}
