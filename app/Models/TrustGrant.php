<?php

namespace App\Models;

use App\Enums\ActionType;
use App\Enums\TrustGrantState;
use Database\Factories\TrustGrantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Whether Donna may do one kind of thing in one repo without asking. Trust
 * is per repo: nothing is shared between repos, and a repo created later
 * starts with none.
 *
 * A row is `offered` when the question has been put to Josh, `granted` when
 * his tap said yes, `declined` when it said no and `revoked` when he took
 * it back. At most one row per type and repo is live (offered or granted);
 * the rest are history, and the latest of them marks where the count of
 * approvals starts again.
 *
 * Written only by `App\Actions\Trust`.
 */
#[Fillable(['action_type', 'repository_id', 'state', 'offered_at', 'granted_at', 'revoked_at', 'grant_action_id'])]
class TrustGrant extends Model
{
    /** @use HasFactory<TrustGrantFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Repository, $this>
     */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(Repository::class);
    }

    /**
     * The approved action that granted it.
     *
     * @return BelongsTo<Action, $this>
     */
    public function grantAction(): BelongsTo
    {
        return $this->belongsTo(Action::class, 'grant_action_id');
    }

    /**
     * @param  Builder<TrustGrant>  $query
     */
    #[Scope]
    protected function live(Builder $query): void
    {
        $query->whereIn('state', [TrustGrantState::Offered, TrustGrantState::Granted]);
    }

    /**
     * @param  Builder<TrustGrant>  $query
     */
    #[Scope]
    protected function granted(Builder $query): void
    {
        $query->where('state', TrustGrantState::Granted);
    }

    public function isGranted(): bool
    {
        return $this->state === TrustGrantState::Granted;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action_type' => ActionType::class,
            'state' => TrustGrantState::class,
            'offered_at' => 'datetime',
            'granted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
