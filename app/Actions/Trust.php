<?php

namespace App\Actions;

use App\Enums\ActionStatus;
use App\Enums\ActionTier;
use App\Enums\ActionType;
use App\Enums\TrustGrantState;
use App\Models\Action;
use App\Models\Repository;
use App\Models\TrustGrant;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Whether Donna may do something outside herself without asking, and how
 * she comes to be allowed. All of it is code reading the log; the model
 * decides none of it.
 *
 * Trust is one action type in one repo. Ten approvals in a row, each as
 * first proposed, earn an offer to stop asking there. Only Josh's tap
 * grants it. Taking it back takes effect at once and starts the count again.
 */
class Trust
{
    /**
     * The grant that lets this action run now without a tap, if one does.
     * None in a public repo for her own words, and none for words that
     * notify someone: those always ask. The check is on the stored text.
     */
    public function covering(Action $action): ?TrustGrant
    {
        $repository = $action->repository;

        if ($action->tier !== ActionTier::External || $repository === null || ! $this->mayRunSilently($action->type, $repository)) {
            return null;
        }

        if ($action->pings() !== []) {
            return null;
        }

        return TrustGrant::query()->granted()
            ->where('action_type', $action->type)
            ->where('repository_id', $repository->id)
            ->first();
    }

    /**
     * Whether trust can apply to this type in this repo at all. What she
     * writes in a public repo is visible to anyone, so it is never silent.
     */
    public function mayRunSilently(ActionType $type, Repository $repository): bool
    {
        return $repository->private || $type->canBeTrustedInPublic();
    }

    /**
     * How many of this type Josh has approved in a row in this repo, each
     * exactly as first proposed, since the count last started again: up to
     * the number that earns an offer. A decline or a replaced draft starts
     * it again, and so does taking trust back.
     *
     * @param  bool  $sinceLastOffer  Count only what came after the question was last put to him, so an offer isn't repeated until it is earned anew.
     */
    public function approvedInARow(ActionType $type, Repository $repository, bool $sinceLastOffer = false): int
    {
        $since = $this->countsFrom($type, $repository, $sinceLastOffer);

        $count = 0;

        // What ran under trust needed no approval, so it neither counts nor breaks the run.
        $recent = Action::query()
            ->where('type', $type)
            ->where('repository_id', $repository->id)
            ->where('autonomous', false)
            // By when Josh decided, not when she proposed: a card left waiting and then declined is his latest word.
            ->when($since !== null, fn ($query) => $query->where('decided_at', '>', $since))
            ->whereIn('status', [ActionStatus::Executed, ActionStatus::Declined, ActionStatus::Superseded])
            ->orderByDesc('decided_at')
            ->orderByDesc('id')
            ->limit(config('donna.actions.trust_after'))
            ->get(['id', 'status', 'autonomous', 'supersedes_id']);

        foreach ($recent as $action) {
            if (! $action->wasApprovedAsWritten()) {
                break;
            }

            $count++;
        }

        return $count;
    }

    /**
     * The offers Donna should make now: each type and repo where the count
     * has reached the threshold and trust isn't already granted. Never her
     * own words in a public repo.
     *
     * @return Collection<int, array{type: ActionType, repository: Repository, approved: int}>
     */
    public function offersDue(): Collection
    {
        $threshold = config('donna.actions.trust_after');

        $pairs = Action::query()
            ->where('tier', ActionTier::External)
            ->where('status', ActionStatus::Executed)
            ->where('autonomous', false)
            ->whereNotNull('repository_id')
            ->groupBy('type', 'repository_id')
            ->havingRaw('count(*) >= ?', [$threshold])
            ->get(['type', 'repository_id']);

        if ($pairs->isEmpty()) {
            return new Collection;
        }

        $repositories = Repository::query()->active()->findMany($pairs->pluck('repository_id')->unique())->keyBy('id');

        return $pairs
            ->map(function (Action $pair) use ($repositories, $threshold): ?array {
                $repository = $repositories->get($pair->repository_id);

                if ($repository === null || ! $pair->type->canBeOffered() || ! $this->mayRunSilently($pair->type, $repository) || $this->isGranted($pair->type, $repository)) {
                    return null;
                }

                $approved = $this->approvedInARow($pair->type, $repository, sinceLastOffer: true);

                return $approved >= $threshold ? ['type' => $pair->type, 'repository' => $repository, 'approved' => $approved] : null;
            })
            ->filter()
            ->values();
    }

    /**
     * The question has been put to Josh: by Donna offering, or by a card
     * asking for his tap. It isn't put again until the count is reached anew.
     */
    public function noteOffered(ActionType $type, Repository $repository): TrustGrant
    {
        return DB::transaction(function () use ($type, $repository): TrustGrant {
            $live = $this->live($type, $repository);

            if ($live?->isGranted()) {
                return $live;
            }

            $live ??= new TrustGrant(['action_type' => $type, 'repository_id' => $repository->id]);
            $live->fill(['state' => TrustGrantState::Offered, 'offered_at' => now()])->save();

            return $live;
        });
    }

    /**
     * Josh tapped yes on the card. From now on this type runs in this repo without asking.
     */
    public function grant(ActionType $type, Repository $repository, Action $by): TrustGrant
    {
        return DB::transaction(function () use ($type, $repository, $by): TrustGrant {
            $grant = $this->live($type, $repository) ?? new TrustGrant(['action_type' => $type, 'repository_id' => $repository->id]);

            $grant->fill([
                'state' => TrustGrantState::Granted,
                'offered_at' => $grant->offered_at ?? $by->proposed_at,
                'granted_at' => now(),
                'grant_action_id' => $by->id,
            ])->save();

            return $grant;
        });
    }

    /**
     * Josh tapped no on the card.
     */
    public function decline(ActionType $type, Repository $repository): void
    {
        TrustGrant::query()
            ->where('action_type', $type)
            ->where('repository_id', $repository->id)
            ->where('state', TrustGrantState::Offered)
            ->update(['state' => TrustGrantState::Declined, 'updated_at' => now()]);
    }

    /**
     * An offer Josh never saw is forgotten: the reply that carried its card
     * failed, so the question hasn't been put to him.
     */
    public function withdrawOffer(ActionType $type, Repository $repository): void
    {
        TrustGrant::query()
            ->where('action_type', $type)
            ->where('repository_id', $repository->id)
            ->where('state', TrustGrantState::Offered)
            ->delete();
    }

    /**
     * Take trust back, at once, in each of these repos as they are now. The
     * count starts again in every one of them, so she offers again only
     * after ten new approvals as written.
     *
     * @param  Collection<int, Repository>  $repositories
     * @param  list<ActionType>  $types
     * @return Collection<int, TrustGrant> What was taken back, and where the count was reset.
     */
    public function revoke(Collection $repositories, array $types): Collection
    {
        return DB::transaction(function () use ($repositories, $types): Collection {
            $revoked = new Collection;

            foreach ($repositories as $repository) {
                foreach ($types as $type) {
                    $live = $this->live($type, $repository);

                    // Nothing granted or offered, and no approvals counting toward an offer: nothing to take back.
                    if ($live === null && $this->approvedInARow($type, $repository) === 0) {
                        continue;
                    }

                    $grant = $live ?? new TrustGrant(['action_type' => $type, 'repository_id' => $repository->id]);
                    $grant->fill(['state' => TrustGrantState::Revoked, 'revoked_at' => now()])->save();

                    $revoked->push($grant->setRelation('repository', $repository));
                }
            }

            return $revoked;
        });
    }

    /**
     * Everything Donna is trusted with right now, repo by repo.
     *
     * @return Collection<int, TrustGrant>
     */
    public function held(): Collection
    {
        return TrustGrant::query()->granted()
            ->whereHas('repository', fn ($query) => $query->active())
            ->with('repository')
            ->orderBy('id')
            ->get()
            ->filter(fn (TrustGrant $grant): bool => $this->mayRunSilently($grant->action_type, $grant->repository))
            ->values();
    }

    public function isGranted(ActionType $type, Repository $repository): bool
    {
        return TrustGrant::query()->granted()
            ->where('action_type', $type)
            ->where('repository_id', $repository->id)
            ->exists();
    }

    /**
     * The one row that is offered or granted for a type in a repo. Locked, so two writers can't both make one.
     */
    private function live(ActionType $type, Repository $repository): ?TrustGrant
    {
        return TrustGrant::query()->live()
            ->where('action_type', $type)
            ->where('repository_id', $repository->id)
            ->lockForUpdate()
            ->first();
    }

    /**
     * When the count last started again for a type in a repo: the last time
     * trust was taken back there. For deciding whether to offer, also the
     * last time the question was put to Josh.
     */
    private function countsFrom(ActionType $type, Repository $repository, bool $sinceLastOffer): ?CarbonInterface
    {
        return TrustGrant::query()
            ->where('action_type', $type)
            ->where('repository_id', $repository->id)
            ->get(['offered_at', 'revoked_at'])
            ->flatMap(fn (TrustGrant $grant): array => [$sinceLastOffer ? $grant->offered_at : null, $grant->revoked_at])
            ->filter()
            ->max();
    }
}
