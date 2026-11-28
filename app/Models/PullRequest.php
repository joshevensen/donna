<?php

namespace App\Models;

use App\Code\Ci;
use App\Enums\CiResult;
use App\Enums\PullRequestState;
use Database\Factories\PullRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A pull request in one of Josh's repos, as it is on the host, with the
 * commit its branch is on now. Its CI is worked out from the checks on that
 * commit only.
 */
#[Fillable([
    'repository_id', 'external_id', 'number', 'title', 'body', 'state', 'draft', 'author', 'head_branch',
    'head_sha', 'base_branch', 'assignees', 'milestone_id', 'url', 'opened_at', 'closed_at', 'merged_at',
    'external_updated_at',
])]
class PullRequest extends Model
{
    /** @use HasFactory<PullRequestFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'state' => 'open',
        'draft' => false,
        'assignees' => '[]',
    ];

    /**
     * @return BelongsTo<Repository, $this>
     */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(Repository::class);
    }

    /**
     * @return BelongsTo<Milestone, $this>
     */
    public function milestone(): BelongsTo
    {
        return $this->belongsTo(Milestone::class);
    }

    /**
     * The issues this pull request closes, as the host reports them. One
     * deleted on the host is gone from here too.
     *
     * @return BelongsToMany<Issue, $this>
     */
    public function issues(): BelongsToMany
    {
        return $this->belongsToMany(Issue::class)->whereNull('issues.removed_at');
    }

    /**
     * Conversation comments, reviews and review comments still on the host, oldest first.
     *
     * @return MorphMany<Comment, $this>
     */
    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable')->whereNull('removed_at')->orderBy('posted_at')->orderBy('id');
    }

    /**
     * Every check run and commit status seen for it, on any of its commits.
     *
     * @return HasMany<Check, $this>
     */
    public function checks(): HasMany
    {
        return $this->hasMany(Check::class);
    }

    /**
     * @return MorphMany<SourceChunk, $this>
     */
    public function chunks(): MorphMany
    {
        return $this->morphMany(SourceChunk::class, 'chunkable');
    }

    /**
     * @param  Builder<PullRequest>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->where('pull_requests.state', PullRequestState::Open);
    }

    public function isOpen(): bool
    {
        return $this->state === PullRequestState::Open;
    }

    /**
     * The latest run of each check on the current head commit, by name.
     *
     * @return Collection<int, Check>
     */
    public function currentChecks(): Collection
    {
        return Ci::current($this->checks, $this->head_sha);
    }

    /**
     * Passing, failing, running or none: code's answer, from the current checks.
     */
    public function ci(): CiResult
    {
        return Ci::result($this->checks, $this->head_sha);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'state' => PullRequestState::class,
            'draft' => 'boolean',
            'assignees' => 'array',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'merged_at' => 'datetime',
            'external_updated_at' => 'datetime',
        ];
    }
}
