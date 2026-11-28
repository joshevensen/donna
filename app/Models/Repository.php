<?php

namespace App\Models;

use Database\Factories\RepositoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One of Josh's code repositories, synced from its host. A repo belongs to
 * at most one project; a project can have several.
 *
 * An archived repo, or one Donna can no longer see, is marked and leaves her
 * lists and her search. Its rows stay, so it comes back whole if it returns.
 */
#[Fillable([
    'integration_id', 'external_id', 'owner', 'name', 'url', 'default_branch', 'description', 'private',
    'project_id', 'pushed_at', 'archived_at', 'removed_at', 'synced_at',
])]
class Repository extends Model
{
    /** @use HasFactory<RepositoryFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Integration, $this>
     */
    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return HasMany<Milestone, $this>
     */
    public function milestones(): HasMany
    {
        return $this->hasMany(Milestone::class);
    }

    /**
     * @return HasMany<Issue, $this>
     */
    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }

    /**
     * @return HasMany<PullRequest, $this>
     */
    public function pullRequests(): HasMany
    {
        return $this->hasMany(PullRequest::class);
    }

    /**
     * @return HasMany<Document, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * @return HasMany<SourceChunk, $this>
     */
    public function chunks(): HasMany
    {
        return $this->hasMany(SourceChunk::class);
    }

    /**
     * Repos Donna lists and searches: not archived, and still hers to see.
     *
     * @param  Builder<Repository>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('repositories.archived_at')->whereNull('repositories.removed_at');
    }

    /**
     * By name, in the same order on every server: byte order, whatever the
     * database's own collation makes of hyphens and capitals.
     *
     * @param  Builder<Repository>  $query
     */
    #[Scope]
    protected function byName(Builder $query): void
    {
        $query->orderByRaw('repositories.name collate "C"')->orderBy('repositories.id');
    }

    public function isActive(): bool
    {
        return $this->archived_at === null && $this->removed_at === null;
    }

    /**
     * "owner/name", which is unique on the host.
     */
    public function fullName(): string
    {
        return "{$this->owner}/{$this->name}";
    }

    /**
     * What the repo is called to Josh: its bare name on his own account,
     * "owner/name" anywhere else.
     */
    public function displayName(): string
    {
        $own = config('donna.github.accounts')[0] ?? null;

        return $own !== null && strcasecmp($own, $this->owner) === 0 ? $this->name : $this->fullName();
    }

    /**
     * Whether the repo counts as part of a project: linked to one Josh has
     * agreed to track. A proposal or a dropped project doesn't count.
     */
    public function isInProject(): bool
    {
        return $this->project !== null && $this->project->isTracked();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'private' => 'boolean',
            'pushed_at' => 'datetime',
            'archived_at' => 'datetime',
            'removed_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }
}
