<?php

namespace App\Actions\Executors;

use App\Actions\Contracts\Executor;
use App\Enums\CharacterProfileStatus;
use App\Models\Action;
use App\Models\CharacterProfile;
use Illuminate\Support\Facades\DB;

/**
 * Settles a change Donna proposed to her own character: it becomes who she
 * is, or it is rejected. Her character is the head of every prompt, so who
 * may change it matters as much as any write outside her. On Josh's word in
 * the chat this runs at once; when the proposal was written, or is being
 * approved, in a reply that read text from outside, only his tap runs it.
 */
class DecideCharacter implements Executor
{
    public function stale(Action $action): ?string
    {
        return CharacterProfile::query()->whereKey($action->payload['character_profile_id'])->where('status', CharacterProfileStatus::Proposed)->exists()
            ? null
            : "Version {$action->payload['version']} is no longer waiting on a decision.";
    }

    public function execute(Action $action): array
    {
        return DB::transaction(function () use ($action): array {
            $proposal = CharacterProfile::query()->lockForUpdate()->findOrFail($action->payload['character_profile_id']);
            $approve = (bool) $action->payload['approved'];

            if ($approve) {
                CharacterProfile::query()
                    ->where('status', CharacterProfileStatus::Active)
                    ->update(['status' => CharacterProfileStatus::Superseded]);
            }

            $proposal->update(['status' => $approve ? CharacterProfileStatus::Active : CharacterProfileStatus::Rejected, 'decided_at' => now()]);

            return ['version' => $proposal->version, 'approved' => $approve];
        });
    }

    public function unknown(): string
    {
        return 'Something went wrong while saving that. Nothing about me changed.';
    }
}
