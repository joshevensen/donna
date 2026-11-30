<?php

namespace App\Integrations\GitHub\Writes;

use App\Enums\CommentKind;
use App\Models\Action;

/**
 * Posts a comment on an issue or a pull request: the stored words, once.
 * GitHub treats a pull request's conversation as an issue's, so both go to
 * the same address.
 */
class PostComment extends Writer
{
    public function stale(Action $action): ?string
    {
        return $this->gone($action);
    }

    public function execute(Action $action): array
    {
        $on = $this->target($action);

        $comment = $this->send($action->repository, 'POST', "/issues/{$action->payload['number']}/comments", [
            'body' => $action->payload['body'],
        ])->json();

        // It is posted. Her own copy follows; if that fails the webhook brings it.
        rescue(fn () => $this->importer->comment($on, CommentKind::Conversation, $comment));

        return ['url' => $comment['html_url'] ?? null, 'comment_id' => (string) ($comment['id'] ?? '')];
    }
}
