<?php

namespace App\Actions;

use App\Enums\ActionStatus;
use App\Enums\ActionTier;
use App\Enums\ActionType;
use App\Models\Action;
use App\Models\Message;

/**
 * The one line Donna's reply carries after she did something outside
 * herself without asking, under trust. Written by code from the log, so it
 * is there whatever the model chose to say: nothing she posts is silent.
 */
class Report
{
    /**
     * The lines for a reply: one per action that ran in it under a grant,
     * and one per action that was tried under a grant and failed, since
     * that has no card to say so.
     *
     * @return list<string>
     */
    public static function for(Message $reply): array
    {
        return Action::query()
            ->where('message_id', $reply->id)
            ->where('tier', ActionTier::External)
            ->where('autonomous', true)
            ->whereIn('status', [ActionStatus::Executed, ActionStatus::Failed])
            ->with('repository')
            ->orderBy('id')
            ->get()
            ->map(fn (Action $action): string => $action->status === ActionStatus::Executed
                ? self::line($action)
                : "Tried without asking, and it failed: {$action->summary}. {$action->error}")
            ->all();
    }

    public static function line(Action $action): string
    {
        $repository = $action->repository?->displayName() ?? ($action->payload['repository'] ?? 'GitHub');
        $link = filled($action->result['url'] ?? null) ? " [View on GitHub]({$action->result['url']})" : '';

        return match ($action->type) {
            ActionType::GitHubComment => "Commented on {$repository} #{$action->payload['number']}.",
            ActionType::GitHubIssueCreate => 'Filed '.(isset($action->result['number']) ? "#{$action->result['number']}" : 'an issue')." in {$repository}.",
            ActionType::GitHubLabel => "Changed labels on {$repository} #{$action->payload['number']}: ".implode('; ', array_filter([
                ($action->result['added'] ?? []) === [] ? null : 'added '.implode(', ', $action->result['added']),
                ($action->result['removed'] ?? []) === [] ? null : 'removed '.implode(', ', $action->result['removed']),
            ])).'.',
            default => "{$action->summary}.",
        }.$link;
    }
}
