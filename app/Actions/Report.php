<?php

namespace App\Actions;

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
     * The lines for a reply: one per action that ran in it under a grant.
     *
     * @return list<string>
     */
    public static function for(Message $reply): array
    {
        return Action::query()
            ->where('message_id', $reply->id)
            ->whereNotNull('trust_grant_id')
            ->where('status', 'executed')
            ->with('repository')
            ->orderBy('id')
            ->get()
            ->map(self::line(...))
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
