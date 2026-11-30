<?php

namespace App\Actions\Executors;

use App\Actions\Contracts\Executor;
use App\Memory\FactWriter;
use App\Models\Action;
use App\Models\Fact;

/**
 * Forgets a fact for good: it and every earlier version of it. On Josh's
 * word this runs at once; when the reply read text from outside, or he has
 * lately said no to forgetting it, it is his tap that runs it. The log
 * keeps the facts' numbers and never their words: remembering what was
 * forgotten would defeat it.
 *
 * What is forgotten is exactly what was listed when it was proposed. If the
 * fact has gained or lost a version since, the approval no longer matches
 * what the card showed, and nothing is forgotten.
 */
class ForgetFact implements Executor
{
    public function __construct(private FactWriter $facts) {}

    public function stale(Action $action): ?string
    {
        $fact = Fact::query()->find($action->payload['fact_id']);

        return match (true) {
            $fact === null => "Fact #{$action->payload['fact_id']} is already gone.",
            $this->facts->chain($fact) !== $action->payload['fact_ids'] => "Fact #{$action->payload['fact_id']} has changed since this was asked, so it isn't what the card showed. Nothing was forgotten; ask again.",
            default => null,
        };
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
