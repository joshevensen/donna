<?php

namespace App\Actions\Executors;

use App\Actions\Contracts\Executor;
use App\Actions\Trust;
use App\Enums\ActionType;
use App\Models\Action;

/**
 * Lets Donna stop asking before one kind of thing in one repo. Loosening
 * trust is itself an action that always waits for Josh's tap: if saying yes
 * in the chat could grant it, text she reads could grant it too.
 */
class GrantTrust implements Executor
{
    public function __construct(private Trust $trust) {}

    public function stale(Action $action): ?string
    {
        $repository = $action->repository;
        $type = ActionType::from($action->payload['action_type']);

        return match (true) {
            $repository === null || ! $repository->isActive() => 'That repo is no longer one I can see, so there is nothing to trust me with there.',
            ! $this->trust->mayRunSilently($type, $repository) => "{$repository->displayName()} is public now, so I always ask before {$type->doing()} there.",
            default => null,
        };
    }

    public function execute(Action $action): array
    {
        $grant = $this->trust->grant(ActionType::from($action->payload['action_type']), $action->repository, $action);

        return ['trust_grant_id' => $grant->id];
    }

    public function unknown(): string
    {
        return 'Something went wrong while saving that. Nothing changed: I will keep asking.';
    }
}
