<?php

namespace App\Actions;

use App\Models\Action;
use App\Models\Message;
use Illuminate\Support\Collection;

/**
 * What is known about the reply being written while its tools run: which
 * reply it is, what it had already done before the model call now being
 * made, and whether it has read text from outside.
 *
 * A reply is written again from the start when it is retried, and the model
 * rarely words a change the same way twice. So the actions already recorded
 * for the reply are told to her, and an identical one is refused outright.
 * A repeat inside one call is hers to make: deleting line 2 twice is two
 * edits.
 *
 * One per job (a scoped binding), begun before each model call.
 */
class ReplyAttempt
{
    private ?Message $reply = null;

    /**
     * @var Collection<int, Action>
     */
    private Collection $earlier;

    private bool $readOutsideText = false;

    public function __construct()
    {
        $this->earlier = new Collection;
    }

    /**
     * Note what the reply has done so far. Called before each model call.
     *
     * @param  bool  $readOutsideText  Her memory block for this reply holds text synced from GitHub.
     */
    public function begin(Message $reply, bool $readOutsideText = false): void
    {
        // A reply's later calls keep what its earlier ones read; a different reply starts clean.
        $this->readOutsideText = $readOutsideText || ($this->reply?->is($reply) && $this->readOutsideText);
        $this->reply = $reply;

        $this->earlier = Action::query()
            ->where('message_id', $reply->id)
            ->orderBy('id')
            ->get();
    }

    /**
     * The reply being written, when there is one.
     */
    public function reply(): ?Message
    {
        return $this->reply;
    }

    /**
     * The reply has put text in front of her that neither she nor Josh
     * wrote: something synced from GitHub, or a web page. Called by
     * whatever returns such text.
     */
    public function noteOutsideText(): void
    {
        $this->readOutsideText = true;
    }

    public function hasReadOutsideText(): bool
    {
        return $this->readOutsideText;
    }

    /**
     * The action an identical operation already recorded, if it still
     * stands: one that failed, was declined or was replaced may be tried again.
     */
    public function alreadyDid(string $operationHash): ?Action
    {
        return $this->earlier->first(fn (Action $action): bool => $action->operation_hash === $operationHash && $action->status->isLive());
    }

    /**
     * What the reply had already done, in words, for the prompt of a reply that is being written again.
     *
     * @return list<string>
     */
    public function summaries(): array
    {
        return $this->earlier
            ->filter(fn (Action $action): bool => $action->status->isLive())
            ->map(fn (Action $action): string => $action->isPending()
                ? "{$action->summary} (action #{$action->id}: proposed, and waiting for Josh's tap)"
                : $action->summary)
            ->values()
            ->all();
    }
}
