<?php

namespace App\Models;

use Database\Factories\SourceChunkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\AsVector;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One piece of synced text (a doc, an issue, a pull request or a comment),
 * cut at a logical boundary and embedded on its own, so a plain-language
 * question about a project can find it. Derived data, not memory: rebuilt
 * when the text changes and deleted when its source is.
 */
#[Fillable(['repository_id', 'chunkable_type', 'chunkable_id', 'position', 'heading_path', 'body', 'content_hash', 'embedding'])]
#[Hidden(['embedding', 'search'])]
class SourceChunk extends Model
{
    /** @use HasFactory<SourceChunkFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Repository, $this>
     */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(Repository::class);
    }

    /**
     * The document, issue, pull request or comment it is a piece of.
     *
     * @return MorphTo<Model, $this>
     */
    public function chunkable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * What is embedded: the text with where it sits, so a section about
     * "Wholesale" also knows which repo's pricing doc it belongs to.
     */
    public function embeddingText(): string
    {
        return $this->repository->displayName().(filled($this->heading_path) ? " › {$this->heading_path}" : '')."\n".$this->body;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'embedding' => AsVector::class,
        ];
    }
}
