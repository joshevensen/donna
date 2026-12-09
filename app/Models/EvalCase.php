<?php

namespace App\Models;

use App\Enums\EvalCaseStatus;
use App\Enums\EvalKind;
use App\Enums\EvalSignal;
use App\Enums\EvalVerdict;
use Database\Factories\EvalCaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One thing to test: an exchange, a tagging or a fact, with Josh's verdict
 * and the exact request that produced it, copied out of its trace when the
 * case was made so it outlives the trace.
 *
 * `requests` holds `first` and `last` for a reply (what she chose to do,
 * and what she said given the tool results as they were; `last` is absent
 * when the reply took one step), and `request` for tagging and extraction.
 */
#[Fillable([
    'kind', 'status', 'signal', 'verdict', 'note', 'message_id', 'fact_id', 'original_model', 'original_output',
    'expected', 'requests', 'request_hash', 'input_tokens', 'output_tokens', 'replayable', 'reviewed_at',
])]
class EvalCase extends Model
{
    /** @use HasFactory<EvalCaseFactory> */
    use HasFactory;

    /**
     * The exchange it came from: Donna's reply for a reply case, Josh's message for tagging.
     *
     * @return BelongsTo<Message, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    /**
     * The extracted fact, for an extraction case.
     *
     * @return BelongsTo<Fact, $this>
     */
    public function fact(): BelongsTo
    {
        return $this->belongsTo(Fact::class);
    }

    /**
     * @return HasMany<EvalResult, $this>
     */
    public function results(): HasMany
    {
        return $this->hasMany(EvalResult::class);
    }

    /**
     * Cases that are replayed: active, and with a request to replay.
     *
     * @param  Builder<EvalCase>  $query
     */
    #[Scope]
    protected function inTheSet(Builder $query): void
    {
        $query->where('status', EvalCaseStatus::Active)->where('replayable', true)->whereNotNull('requests');
    }

    /**
     * The request a step of this case replays, as it was sent.
     *
     * @return array<string, mixed>|null
     */
    public function request(string $step): ?array
    {
        return $this->requests[$step] ?? null;
    }

    /**
     * A reply that took more than one step, so its first and last are replayed apart.
     */
    public function hasTwoSteps(): bool
    {
        return $this->request('last') !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => EvalKind::class,
            'status' => EvalCaseStatus::class,
            'signal' => EvalSignal::class,
            'verdict' => EvalVerdict::class,
            'original_output' => 'array',
            'expected' => 'array',
            'requests' => 'array',
            'replayable' => 'boolean',
            'reviewed_at' => 'datetime',
        ];
    }
}
