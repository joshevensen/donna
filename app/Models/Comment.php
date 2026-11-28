<?php

namespace App\Models;

use App\Enums\CommentKind;
use Database\Factories\CommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Something someone wrote on an issue or a pull request. It is threaded
 * under what it belongs to and is never one of Donna's Messages: these are
 * other people's words on the host, not the conversation.
 */
#[Fillable([
    'commentable_type', 'commentable_id', 'external_id', 'kind', 'author', 'body', 'path', 'line', 'url',
    'posted_at', 'removed_at', 'external_updated_at',
])]
class Comment extends Model
{
    /** @use HasFactory<CommentFactory> */
    use HasFactory;

    /**
     * The issue or pull request it was written on.
     *
     * @return MorphTo<Model, $this>
     */
    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return MorphMany<SourceChunk, $this>
     */
    public function chunks(): MorphMany
    {
        return $this->morphMany(SourceChunk::class, 'chunkable');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => CommentKind::class,
            'line' => 'integer',
            'posted_at' => 'datetime',
            'removed_at' => 'datetime',
            'external_updated_at' => 'datetime',
        ];
    }
}
