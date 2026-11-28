<?php

namespace App\Models;

use App\Enums\IssueState;
use Database\Factories\IssueFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * An issue in one of Josh's repos, as it is on the host. Its text is
 * whoever wrote it, never Donna's or Josh's words in the conversation.
 *
 * One deleted on the host, or moved somewhere Donna doesn't sync, is marked
 * removed: it leaves every list and search, and she stops citing it.
 */
#[Fillable([
    'repository_id', 'external_id', 'number', 'title', 'body', 'state', 'author', 'assignees', 'labels',
    'milestone_id', 'url', 'opened_at', 'closed_at', 'removed_at', 'external_updated_at',
])]
class Issue extends Model
{
    /** @use HasFactory<IssueFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'state' => 'open',
        'assignees' => '[]',
        'labels' => '[]',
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
     * The pull requests that close this issue, as the host reports them.
     *
     * @return BelongsToMany<PullRequest, $this>
     */
    public function pullRequests(): BelongsToMany
    {
        return $this->belongsToMany(PullRequest::class);
    }

    /**
     * The comments still on the host, oldest first.
     *
     * @return MorphMany<Comment, $this>
     */
    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable')->whereNull('removed_at')->orderBy('posted_at')->orderBy('id');
    }

    /**
     * @return MorphMany<SourceChunk, $this>
     */
    public function chunks(): MorphMany
    {
        return $this->morphMany(SourceChunk::class, 'chunkable');
    }

    /**
     * Issues still on the host.
     *
     * @param  Builder<Issue>  $query
     */
    #[Scope]
    protected function present(Builder $query): void
    {
        $query->whereNull('issues.removed_at');
    }

    /**
     * @param  Builder<Issue>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereNull('issues.removed_at')->where('issues.state', IssueState::Open);
    }

    public function isOpen(): bool
    {
        return $this->state === IssueState::Open;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'state' => IssueState::class,
            'assignees' => 'array',
            'labels' => 'array',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'removed_at' => 'datetime',
            'external_updated_at' => 'datetime',
        ];
    }
}
