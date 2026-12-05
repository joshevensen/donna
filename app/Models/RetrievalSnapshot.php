<?php

namespace App\Models;

use Database\Factories\RetrievalSnapshotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What retrieval considered for one reply: per kind, every ranked candidate
 * with its score, how it was found, and whether it was kept or why it was
 * left out. IDs and scores only, never text. For analyzing Donna through the
 * diagnostics API; nothing in a reply reads it. Kept as long as traces are.
 */
#[Fillable(['message_id', 'data'])]
class RetrievalSnapshot extends Model
{
    /** @use HasFactory<RetrievalSnapshotFactory> */
    use HasFactory, Prunable;

    /**
     * The reply it was recorded for.
     *
     * @return BelongsTo<Message, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    /**
     * Snapshots older than the traces they sit beside.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(config('donna.traces.keep_days')));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['data' => 'array'];
    }
}
