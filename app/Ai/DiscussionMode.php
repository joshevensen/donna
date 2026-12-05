<?php

namespace App\Ai;

use App\Ai\Contracts\Classified;
use App\Enums\ActionTier;
use App\Enums\ActionType;
use App\Models\Message;

/**
 * What discussion mode takes away from Donna. While it is on she is not given
 * any tool that changes a file or reaches outside herself, so the mode is
 * enforced by what she can call, not by what she is told. Memory, people,
 * projects, her character, flagging a reply and linking a repository stay.
 */
class DiscussionMode
{
    /**
     * The line added to her prompt while the mode is on. It can't be enforced
     * in code, and needs no enforcing: she has no tool to act on a change.
     */
    public const string INSTRUCTION = 'Discussion mode is on. Talk things through with Josh, and do not recommend changes until he turns it off or the discussion is over.';

    /**
     * Whether a reply was started in discussion mode.
     */
    public static function isOn(Message $reply): bool
    {
        return (bool) ($reply->meta['discussion'] ?? false);
    }

    /**
     * Whether a tool may be given to Donna in discussion mode. A tool that
     * says nothing about what it changes (a provider's search or fetch) only reads.
     */
    public static function allows(object $tool): bool
    {
        if (! $tool instanceof Classified) {
            return true;
        }

        return collect($tool::changes())->every(fn (ActionType $type): bool => ! self::withheld($type));
    }

    /**
     * The kinds of change withheld: a file's, and anything that reaches outside Donna.
     */
    public static function withheld(ActionType $type): bool
    {
        return str_starts_with($type->value, 'file.') || $type->tier() === ActionTier::External;
    }
}
