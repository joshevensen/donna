<?php

namespace App\Models;

use App\Enums\CostPurpose;
use Database\Factories\TraceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One model call, as it went over the wire: the request body sent, the
 * response that came back, and a summary of the tools it called. For tuning
 * Donna by query; nothing in the app reads it. Kept for a set number of days.
 *
 * `invocation_id` groups the steps of one agent run; for a batched request
 * it is the request's custom ID within its ExtractionRun.
 */
#[Fillable([
    'purpose', 'provider', 'model', 'trigger_type', 'trigger_id', 'cost_id', 'invocation_id',
    'step', 'request', 'response', 'tool_calls', 'error', 'duration_ms',
])]
class Trace extends Model
{
    /** @use HasFactory<TraceFactory> */
    use HasFactory, Prunable;

    /**
     * What caused the call: a Message or an ExtractionRun.
     *
     * @return MorphTo<Model, $this>
     */
    public function trigger(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Cost, $this>
     */
    public function cost(): BelongsTo
    {
        return $this->belongsTo(Cost::class);
    }

    /**
     * Traces older than the retention window.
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
        return [
            'purpose' => CostPurpose::class,
            'request' => 'array',
            'response' => 'array',
            'tool_calls' => 'array',
        ];
    }
}
