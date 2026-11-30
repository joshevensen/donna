<?php

namespace App\Actions\Contracts;

use App\Actions\ActionFailed;
use App\Models\Action;

/**
 * Carries out one kind of action that can wait for Josh's tap. It is given
 * the stored action and does exactly what its payload says, nothing the
 * model said afterwards.
 */
interface Executor
{
    /**
     * Why the action can no longer be done, in plain words, or null when it
     * still can. Asked just before it runs: an approval never expires, so
     * what it is about may have gone in the meantime. Sends nothing.
     */
    public function stale(Action $action): ?string;

    /**
     * Do it, once. Returns what came back, to be kept as the action's result.
     *
     * @return array<string, mixed>
     *
     * @throws ActionFailed When it is known not to have happened.
     */
    public function execute(Action $action): array;

    /**
     * What to say when it can't be known whether it happened: the answer
     * was lost, or the process died partway.
     */
    public function unknown(): string;
}
