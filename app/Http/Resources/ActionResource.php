<?php

namespace App\Http\Resources;

use App\Actions\Trust;
use App\Enums\ActionType;
use App\Models\Action;
use App\Models\CharacterProfile;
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
            'title' => $this->type === ActionType::CharacterDecide
                ? CharacterProfile::query()->whereKey($this->payload['character_profile_id'])->value('change_summary')
                : ($this->payload['title'] ?? null),
            'text' => $this->text(),
            'labels' => $this->type === ActionType::GitHubLabel ? ['add' => $this->payload['add'], 'remove' => $this->payload['remove']] : null,
            // What in the text notifies or links someone, which is why it asks even under trust.
            'pings' => $this->isPending() ? $this->pings() : [],
            'trust' => $trusting === null || $repository === null ? null : [
                'doing' => $trusting->doing(),
                'approved' => app(Trust::class)->approvedInARow($trusting, $repository),
                'needed' => config('donna.actions.trust_after'),
            ],
            'url' => $this->result['url'] ?? null,
            'error' => $this->error,
            // It was sent and nobody knows whether it happened: the card must not say it didn't.
            'unknown' => $this->outcomeIsUnknown(),
            'supersedes_id' => $this->supersedes_id,
            'proposed_at' => $this->proposed_at,
            'decided_at' => $this->decided_at,
        ];
    }

    /**
     * The words that will be posted, exactly. For facts to forget, every
     * fact that would go as it reads now, the one named first; for a change
     * to her character, the whole profile. Both are shown while Josh
     * decides and are never kept in the action itself.
     */
    private function text(): ?string
    {
        if (! $this->isPending() && in_array($this->type, [ActionType::MemoryForget, ActionType::CharacterDecide], true)) {
            return null;
        }

        return match ($this->type) {
            ActionType::MemoryForget => Fact::query()->whereKey($this->payload['fact_ids'] ?? [$this->payload['fact_id']])->orderByDesc('id')->pluck('statement')
                ->map(fn (string $statement, int $index): string => ($index === 0 ? '' : 'An earlier version: ').$statement)
                ->implode("\n\n"),
            ActionType::CharacterDecide => CharacterProfile::query()->whereKey($this->payload['character_profile_id'])->value('body'),
            ActionType::EvalRun => collect($this->payload['models'])
                ->map(fn (array $models, string $kind): string => ucfirst($kind).': '.implode(', ', $models))
                ->push("{$this->payload['cases']} cases. Estimated cost: \$".number_format((float) $this->payload['estimated_usd'], 2).', worked out from what each case cost the first time.')
                ->implode("\n"),
            // What the switch is, worked out by code when it was proposed: the scores, the margin, the cost, and any setting the model may not accept.
            ActionType::ModelSet => $this->payload['card'] ?? null,
            default => $this->payload['body'] ?? null,
        };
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
