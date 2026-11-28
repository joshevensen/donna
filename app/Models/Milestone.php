<?php

namespace App\Models;

use App\Enums\MilestoneState;
use Database\Factories\MilestoneFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A milestone in a repo: a name, maybe a due date, and the issues in it.
 * It is what gives "what's left before January 25?" a real answer.
 */
#[Fillable([
    'repository_id', 'external_id', 'number', 'title', 'description', 'state', 'due_on', 'url',
    'closed_at', 'removed_at', 'external_updated_at',
])]
class Milestone extends Model
{
    /** @use HasFactory<MilestoneFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Repository, $this>
     */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(Repository::class);
    }

    /**
     * @return HasMany<Issue, $this>
     */
    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }

    /**
     * The due date as a calendar day. The host stores a moment, at midnight
     * in its own timezone, which is the same day in UTC.
     */
    public function dueDate(): ?string
    {
        return $this->due_on?->utc()->toDateString();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'state' => MilestoneState::class,
            'due_on' => 'datetime',
            'closed_at' => 'datetime',
            'removed_at' => 'datetime',
            'external_updated_at' => 'datetime',
        ];
    }
}
