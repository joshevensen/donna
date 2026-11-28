<?php

namespace App\Code;

use App\Enums\FileKind;
use App\Files\Chunker;
use App\Models\Comment;
use App\Models\Document;
use App\Models\Issue;
use App\Models\PullRequest;
use App\Models\SourceChunk;

/**
 * Keeps the chunks of a synced doc, issue, pull request or comment matching
 * its current text, so it can be found by a plain-language question. It
 * touches the database only: the vectors are filled in by EmbedSourceChunks,
 * and until then the chunks are found by full-text search.
 *
 * Something removed on the host has no chunks: it leaves search with them.
 */
class SourceIndexer
{
    public function __construct(private Chunker $chunker) {}

    /**
     * Rebuild the chunks from the current text. A chunk whose text hasn't
     * changed keeps its row, and with it its embedding.
     */
    public function sync(Document|Issue|PullRequest|Comment $source): void
    {
        $text = $this->text($source);

        if ($text === null) {
            $this->forget($source);

            return;
        }

        $label = $this->label($source);
        $repositoryId = $this->repositoryId($source);
        $existing = $source->chunks()->get(['id', 'position', 'content_hash'])->groupBy('content_hash');

        foreach ($this->chunker->chunk(FileKind::Markdown, $text) as $position => $piece) {
            $path = $label.(filled($piece['heading_path']) ? " › {$piece['heading_path']}" : '');
            $hash = hash('sha256', $path."\n".$piece['body']);

            /** @var SourceChunk|null $same */
            $same = $existing->get($hash)?->shift();

            if ($same === null) {
                $source->chunks()->create([
                    'repository_id' => $repositoryId,
                    'position' => $position,
                    'heading_path' => $path,
                    'body' => $piece['body'],
                    'content_hash' => $hash,
                ]);
            } elseif ($same->position !== $position) {
                $same->update(['position' => $position]);
            }
        }

        SourceChunk::query()->whereKey($existing->flatten()->pluck('id'))->delete();
    }

    /**
     * Drop a source's chunks: it is gone from the host, so it is gone from search.
     */
    public function forget(Document|Issue|PullRequest|Comment $source): void
    {
        $source->chunks()->delete();
    }

    /**
     * The text worth finding, or null when there is none to index.
     */
    private function text(Document|Issue|PullRequest|Comment $source): ?string
    {
        if (! $source instanceof PullRequest && $source->removed_at !== null) {
            return null;
        }

        // A comment on an issue that is itself gone goes with it.
        if ($source instanceof Comment && $source->commentable instanceof Issue && $source->commentable->removed_at !== null) {
            return null;
        }

        $body = $source->body;

        // Markers and notes hidden in HTML comments are for tools, not for reading.
        $body = trim(preg_replace('/<!--.*?-->/s', '', (string) $body) ?? '');

        if ($source instanceof Issue || $source instanceof PullRequest) {
            // An issue with no description is still its title.
            return $body === '' ? $source->title : $body;
        }

        return $body === '' ? null : $body;
    }

    /**
     * Where a chunk comes from, in words a search can match: the doc's path,
     * or the issue's number and title.
     */
    private function label(Document|Issue|PullRequest|Comment $source): string
    {
        return match (true) {
            $source instanceof Document => $source->path,
            $source instanceof Issue => "#{$source->number} {$source->title}",
            $source instanceof PullRequest => "PR #{$source->number} {$source->title}",
            default => $this->label($source->commentable).' › comment by '.($source->author ?? 'someone'),
        };
    }

    private function repositoryId(Document|Issue|PullRequest|Comment $source): int
    {
        return $source instanceof Comment ? $source->commentable->repository_id : $source->repository_id;
    }
}
