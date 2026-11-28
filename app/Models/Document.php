<?php

namespace App\Models;

use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A markdown file from a repo's default branch: a README, a doc, one of
 * Orc's rules. Read-only here; the repo is where it is edited. A file too
 * large to store is listed with the reason and no text.
 */
#[Fillable(['repository_id', 'path', 'blob_sha', 'body', 'size_bytes', 'skipped_reason', 'removed_at'])]
class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Repository, $this>
     */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(Repository::class);
    }

    /**
     * @return MorphMany<SourceChunk, $this>
     */
    public function chunks(): MorphMany
    {
        return $this->morphMany(SourceChunk::class, 'chunkable');
    }

    /**
     * Docs still in the repo.
     *
     * @param  Builder<Document>  $query
     */
    #[Scope]
    protected function present(Builder $query): void
    {
        $query->whereNull('documents.removed_at');
    }

    /**
     * By path, in the order git lists a tree: byte order, the same on every
     * server whatever the database's own collation.
     *
     * @param  Builder<Document>  $query
     */
    #[Scope]
    protected function byPath(Builder $query): void
    {
        $query->orderByRaw('documents.path collate "C"');
    }

    /**
     * The file's name without its folder or extension: "vision" for docs/vision.md.
     */
    public function name(): string
    {
        return pathinfo($this->path, PATHINFO_FILENAME);
    }

    /**
     * Where the file is on the host, on the repo's default branch.
     */
    public function url(): string
    {
        $path = implode('/', array_map(rawurlencode(...), explode('/', $this->path)));

        return "{$this->repository->url}/blob/".rawurlencode($this->repository->default_branch ?? 'HEAD')."/{$path}";
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'removed_at' => 'datetime',
        ];
    }
}
