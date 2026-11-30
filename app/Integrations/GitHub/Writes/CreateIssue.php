<?php

namespace App\Integrations\GitHub\Writes;

use App\Models\Action;

/**
 * Files a new issue: the stored title and body, once.
 */
class CreateIssue extends Writer
{
    public function stale(Action $action): ?string
    {
        return $action->repository === null
            ? 'That repo is no longer one I can see.'
            : $this->access->refusal($action->repository);
    }

    public function execute(Action $action): array
    {
        $issue = $this->send($action->repository, 'POST', '/issues', [
            'title' => $action->payload['title'],
            'body' => $action->payload['body'],
        ])->json();

        // It is filed. Her own copy follows; if that fails the webhook brings it.
        $imported = rescue(fn () => $this->importer->issue($action->repository, $issue));

        return ['url' => $issue['html_url'] ?? null, 'number' => $issue['number'] ?? null, 'issue_id' => $imported?->id];
    }
}
