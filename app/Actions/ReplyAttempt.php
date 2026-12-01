<?php

namespace App\Actions;

use App\Enums\ActionStatus;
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

        // What an earlier attempt at this reply read is remembered, though that attempt's words are gone:
        // what it saved is still here, and may have been written under that text's influence.
        $this->readOutsideText = $this->readOutsideText
            || $this->earlier->contains('read_outside_text', true)
            || Message::query()->whereKey($reply->id)->where('meta->read_outside_text', true)->exists();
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
        if (! $this->readOutsideText && $this->reply !== null) {
            // Kept on the reply itself at once, so a retry of it knows without having read anything.
            Message::query()->whereKey($this->reply->id)->update(['meta->read_outside_text' => true]);
        }

        $this->readOutsideText = true;
    }

    public function hasReadOutsideText(): bool
    {
        return $this->readOutsideText;
    }

    /**
     * The action an identical operation already recorded, if it still
     * stands. One that was declined or replaced, or failed before anything
     * was sent, may be tried again. One that was tried on her own and
     * failed is not: it may have gone through, and is never sent twice.
     */
    public function alreadyDid(string $operationHash): ?Action
    {
        return $this->earlier->first(fn (Action $action): bool => $action->operation_hash === $operationHash && $this->stands($action));
    }

    /**
     * What the reply had already done, in words, for the prompt of a reply that is being written again.
     *
     * @return list<string>
     */
    public function summaries(): array
    {
        return $this->earlier
            ->filter($this->stands(...))
            ->map(fn (Action $action): string => match (true) {
                $action->isPending() => "{$action->summary} (action #{$action->id}: proposed, and waiting for Josh's tap)",
                $action->status === ActionStatus::Failed => "{$action->summary} (tried, and it failed: {$action->error} Do not try it again; tell Josh)",
                default => $action->summary,
            })
            ->values()
            ->all();
    }

    private function stands(Action $action): bool
    {
        return $action->status->isLive() || ($action->status === ActionStatus::Failed && $action->ranUnderTrust());
    }
}
