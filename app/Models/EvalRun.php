<?php

namespace App\Models;

use App\Enums\EvalKind;
use App\Enums\EvalRunKind;
use App\Enums\EvalRunStatus;
use Database\Factories\EvalRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * One replay of the set: the weekly one against the models Donna uses, or a
 * comparison Josh asked for and approved. `summary` is the report's table,
 * worked out by code from the results when the run finished.
 */
#[Fillable([
    'kind', 'status', 'models', 'judge', 'case_ids', 'estimated_usd', 'usd', 'summary',
    'action_id', 'report_message_id', 'started_at', 'finished_at',
])]
class EvalRun extends Model
{
    /** @use HasFactory<EvalRunFactory> */
    use HasFactory;

    /**
     * @return HasMany<EvalResult, $this>
     */
    public function results(): HasMany
    {
        return $this->hasMany(EvalResult::class);
    }

    /**
     * @return HasMany<EvalPair, $this>
     */
    public function pairs(): HasMany
    {
        return $this->hasMany(EvalPair::class);
    }

    /**
     * Josh's tap that started it, for a comparison he asked for.
     *
     * @return BelongsTo<Action, $this>
     */
    public function action(): BelongsTo
    {
        return $this->belongsTo(Action::class);
    }

    /**
     * @return BelongsTo<Message, $this>
     */
    public function reportMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'report_message_id');
    }

    /**
     * Every replay and judgment it paid for.
     *
     * @return MorphMany<Cost, $this>
     */
    public function costs(): MorphMany
    {
        return $this->morphMany(Cost::class, 'trigger');
    }

    /**
     * The task kinds it replays.
     *
     * @return list<EvalKind>
     */
    public function kinds(): array
    {
        return array_values(array_map(EvalKind::from(...), array_keys($this->models)));
    }

    /**
     * The models it replays one kind on.
     *
     * @return list<string>
     */
    public function modelsFor(EvalKind $kind): array
    {
        return $this->models[$kind->value] ?? [];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => EvalRunKind::class,
            'status' => EvalRunStatus::class,
            'models' => 'array',
            'case_ids' => 'array',
            'estimated_usd' => 'decimal:6',
            'usd' => 'decimal:6',
            'summary' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
