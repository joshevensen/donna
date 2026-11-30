<?php

namespace App\Http\Resources;

use App\Actions\Pings;
use App\Actions\Trust;
use App\Enums\ActionType;
use App\Models\Action;
use App\Models\Fact;
use App\Models\Issue;
use App\Models\PullRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An action as its card shows it: what will be done in one line, where, and
 * the exact text that will be posted, never a description of it.
 *
 * @mixin Action
 */
class ActionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $repository = $this->repository;
        $trusting = $this->type === ActionType::TrustGrant ? ActionType::from($this->payload['action_type']) : null;

        return [
            'id' => $this->id,
            'type' => $this->type,
            'status' => $this->status,
            'summary' => $this->summary,
            'repository' => $repository?->displayName(),
            'public' => $repository !== null && ! $repository->private,
            // The issue or pull request it is about, by its title.
            'subject' => $this->subject(),
            'title' => $this->payload['title'] ?? null,
            'text' => $this->text(),
            'labels' => $this->type === ActionType::GitHubLabel ? ['add' => $this->payload['add'], 'remove' => $this->payload['remove']] : null,
            // What in the text notifies or links someone, which is why it asks even under trust.
            'pings' => $this->isPending() ? Pings::in($this->words()) : [],
            'trust' => $trusting === null || $repository === null ? null : [
                'doing' => $trusting->doing(),
                'approved' => app(Trust::class)->approvedInARow($trusting, $repository),
                'needed' => config('donna.actions.trust_after'),
            ],
            'url' => $this->result['url'] ?? null,
            'error' => $this->error,
            'supersedes_id' => $this->supersedes_id,
            'proposed_at' => $this->proposed_at,
            'decided_at' => $this->decided_at,
        ];
    }

    /**
     * The words that will be posted, exactly. For a fact to forget, the
     * fact as it reads now: it is shown while Josh decides and is never
     * kept in the action itself.
     */
    private function text(): ?string
    {
        if ($this->type === ActionType::MemoryForget) {
            return $this->isPending() ? Fact::query()->whereKey($this->payload['fact_id'])->value('statement') : null;
        }

        return $this->payload['body'] ?? null;
    }

    private function subject(): ?string
    {
        $target = $this->payload['target'] ?? null;

        return match ($target['type'] ?? null) {
            'issue' => Issue::query()->whereKey($target['id'])->value('title'),
            'pull_request' => PullRequest::query()->whereKey($target['id'])->value('title'),
            default => null,
        };
    }
}
