<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Ai\Contracts\Classified;
use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Enums\CharacterProfileStatus;
use App\Models\Action;
use App\Models\CharacterProfile;
use App\Models\Message;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class DecideCharacterChange implements Classified, Tool
{
    public function __construct(private Message $message, private Actions $actions) {}

    public static function changes(): array
    {
        return [ActionType::CharacterDecide];
    }

    public function name(): string
    {
        return 'decide_character_change';
    }

    public function description(): string
    {
        return 'Record Josh\'s decision on the character change you proposed: approve it, making it who you are, or reject it. '
            .'Only after Josh has answered the proposal in his own message.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate(['approve' => ['required', 'boolean']]);

        $proposal = CharacterProfile::query()->where('status', CharacterProfileStatus::Proposed)->first();

        if ($proposal === null) {
            return 'There is no proposed character change waiting on a decision.';
        }

        // Donna's character never changes without Josh's approval, and he cannot
        // have approved something first proposed in reply to this very message.
        if ($proposal->proposed_in_message_id === $this->message->id) {
            return 'Josh has not seen this proposal yet. Ask him, and record his decision once he answers.';
        }

        $approve = (bool) $input['approve'];

        // If the proposal itself was written in a reply that had read text from outside, that
        // text may have written it: approving it then takes his tap, as it would in such a reply.
        $writtenAfterReadingOutside = Action::query()
            ->where('type', ActionType::CharacterPropose)
            ->where('payload->character_profile_id', $proposal->id)
            ->where('read_outside_text', true)
            ->exists();

        $action = $this->actions->propose(
            ActionType::CharacterDecide,
            ($approve ? 'Approve' : 'Reject')." character profile version {$proposal->version}",
            ['character_profile_id' => $proposal->id, 'version' => $proposal->version, 'approved' => $approve],
            mustAsk: $approve && $writtenAfterReadingOutside,
        );

        if (is_string($action)) {
            return $action;
        }

        return match ($action->status) {
            ActionStatus::Executed => $approve
                ? "Version {$proposal->version} is now your character profile, starting with your next reply."
                : "Version {$proposal->version} rejected. You stay as you are.",
            ActionStatus::Failed => "Not changed: {$action->error}",
            default => "Not changed yet (action #{$action->id}). Text from GitHub or the web was read on the way to this, so making version {$proposal->version} who you are waits for Josh's tap: "
                .'a card showing the whole profile sits under a reply. Tell him you are asking him to confirm it there. Nothing about you has changed.',
        };
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'approve' => $schema->boolean()->description('True if Josh said yes, false if he said no.')->required(),
        ];
    }
}
