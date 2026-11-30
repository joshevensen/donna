<?php

namespace App\Models;

use App\Actions\Pings;
use App\Enums\ActionStatus;
use App\Enums\ActionTier;
use App\Enums\ActionType;
use Database\Factories\ActionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One thing Donna changed, or wants to. Together the rows are the permanent
 * log of everything she does: what, where, when, in which reply, whether
 * Josh approved it or trust did, and what happened.
 *
 * `payload` is exactly what will be or was done. An approval runs it as
 * stored, and nothing the model says afterwards can change it. It never
 * holds a credential or a token, and for a forgotten fact it holds the
 * fact's number only.
 *
 * Written only by `App\Actions\Actions`. Never deleted.
 */
#[Fillable([
    'type', 'tier', 'status', 'repository_id', 'summary', 'payload', 'payload_hash', 'result', 'error', 'message_id',
    'operation_hash', 'autonomous', 'read_outside_text', 'trust_grant_id', 'supersedes_id', 'proposed_at', 'decided_at', 'executed_at',
])]
class Action extends Model
{
    /** @use HasFactory<ActionFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
        'autonomous' => false,
        'read_outside_text' => false,
    ];

    /**
     * The log is permanent.
     */
    public function delete(): never
    {
        throw new LogicException('Actions are never deleted.');
    }

    /**
     * @return BelongsTo<Repository, $this>
     */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(Repository::class);
    }

    /**
     * The reply it happened in.
     *
     * @return BelongsTo<Message, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    /**
     * The grant that let it run without a tap.
     *
     * @return BelongsTo<TrustGrant, $this>
     */
    public function trustGrant(): BelongsTo
    {
        return $this->belongsTo(TrustGrant::class);
    }

    /**
     * The earlier draft this one replaced.
     *
     * @return BelongsTo<Action, $this>
     */
    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    /**
     * @param  Builder<Action>  $query
     */
    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->where('status', ActionStatus::Pending);
    }

    /**
     * What Josh is, or was, asked about: anything that didn't run on its
     * own. These are the cards under a reply.
     *
     * @param  Builder<Action>  $query
     */
    #[Scope]
    protected function needingATap(Builder $query): void
    {
        $query->where('autonomous', false);
    }

    public function isPending(): bool
    {
        return $this->status === ActionStatus::Pending;
    }

    /**
     * Whether Josh approved it with a tap exactly as it was first proposed:
     * what counts toward trust.
     */
    public function wasApprovedAsWritten(): bool
    {
        return $this->status === ActionStatus::Executed && ! $this->autonomous && $this->supersedes_id === null;
    }

    /**
     * The words that will be posted for everyone to see, title included.
     */
    public function words(): string
    {
        return trim(($this->payload['title'] ?? '')."\n".($this->payload['body'] ?? ''));
    }

    /**
     * What in those words would notify a person or link another issue.
     * Text that does always waits for a tap, whatever trust has been earned.
     *
     * @return list<string>
     */
    public function pings(): array
    {
        return Pings::in((string) ($this->payload['body'] ?? ''), $this->payload['title'] ?? null);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ActionType::class,
            'tier' => ActionTier::class,
            'status' => ActionStatus::class,
            'payload' => 'array',
            'result' => 'array',
            'autonomous' => 'boolean',
            'read_outside_text' => 'boolean',
            'proposed_at' => 'datetime',
            'decided_at' => 'datetime',
            'executed_at' => 'datetime',
        ];
    }
}
