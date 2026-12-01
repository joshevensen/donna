<?php

namespace App\Ai\Tools\Concerns;

use App\Enums\ActionStatus;
use App\Models\Action;

/**
 * For tools that propose an action that may need Josh's tap. The tool only
 * proposes; the action service decides. This puts where the proposal stands
 * into words for the model.
 */
trait ProposesActions
{
    /**
     * What to tell the model about a proposal.
     */
    private function said(Action|string $outcome): string
    {
        if (is_string($outcome)) {
            return $outcome;
        }

        $link = filled($outcome->result['url'] ?? null) ? " ({$outcome->result['url']})" : '';

        return match ($outcome->status) {
            ActionStatus::Pending => ($outcome->wasRecentlyCreated
                ? "Waiting for Josh's approval (action #{$outcome->id}): {$outcome->summary}. A card showing exactly this sits under your reply, with Approve and Decline. "
                : "This is already waiting for Josh's approval (action #{$outcome->id}): {$outcome->summary}. Its card is under the reply it was first proposed in; nothing new was added. ")
                .'Nothing has happened yet, and only his tap makes it happen: say what you are asking him to approve.'
                .$this->whyItAsks($outcome)
                ." If he wants it worded differently, propose the new version with replaces={$outcome->id}.",
            ActionStatus::Executed => $outcome->autonomous
                ? "Done without asking, under the trust Josh granted: {$outcome->summary}{$link}. A line saying so is added to the end of your reply for you: don't say it again."
                : "Already done, on Josh's approval: {$outcome->summary}{$link}.",
            ActionStatus::Executing => "Already under way: {$outcome->summary}.",
            ActionStatus::Failed => $outcome->outcomeIsUnknown()
                ? "It was sent, and it is not known whether it went through: {$outcome->error} Do not send it again. Tell Josh plainly, so he can check."
                : "It didn't go through: {$outcome->error} Tell Josh plainly.",
            ActionStatus::Declined => "Josh declined this (action #{$outcome->id}). Don't propose it again unless he asks.",
            ActionStatus::Superseded => "Action #{$outcome->id} was replaced by a newer draft.",
        };
    }

    /**
     * Why something still asks in a repo where she is trusted, so she can say so.
     */
    private function whyItAsks(Action $action): string
    {
        $pings = $action->pings();

        return $pings === [] ? '' : ' It names '.implode(', ', $pings).', which notifies or links someone, so it always asks, even where you are trusted.';
    }
}
