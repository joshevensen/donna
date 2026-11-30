<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Actions\Change;
use App\Ai\Contracts\Classified;
use App\Enums\ActionType;
use App\Enums\CharacterProfileStatus;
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

        return $this->actions->once(ActionType::CharacterDecide, ['decide_character_change', $proposal->id, $approve], function () use ($proposal, $approve): Change {
            if ($approve) {
                CharacterProfile::query()
                    ->where('status', CharacterProfileStatus::Active)
                    ->update(['status' => CharacterProfileStatus::Superseded]);
            }

            $proposal->update(['status' => $approve ? CharacterProfileStatus::Active : CharacterProfileStatus::Rejected, 'decided_at' => now()]);

            return new Change(
                message: $approve
                    ? "Version {$proposal->version} is now your character profile, starting with your next reply."
                    : "Version {$proposal->version} rejected. You stay as you are.",
                summary: ($approve ? 'Approved' : 'Rejected')." character profile version {$proposal->version}, on Josh's answer",
                payload: ['character_profile_id' => $proposal->id, 'version' => $proposal->version, 'approved' => $approve],
            );
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'approve' => $schema->boolean()->description('True if Josh said yes, false if he said no.')->required(),
        ];
    }
}
