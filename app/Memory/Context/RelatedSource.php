<?php

namespace App\Memory\Context;

use App\Models\Comment;
use App\Models\Document;
use App\Models\Issue;
use App\Models\PullRequest;
use App\Models\SourceChunk;

/**
 * A piece of synced repo text (a doc, an issue, a pull request or a
 * comment) that retrieval surfaced, with what it is a piece of loaded.
 */
final readonly class RelatedSource
{
    /**
     * @param  list<string>  $why  How retrieval found it: by meaning, by words, and whether its project boosted it.
     */
    public function __construct(
        public SourceChunk $chunk,
        public float $score,
        public array $why = [],
    ) {}

    /**
     * Where it is from, in words: the repo, then the doc's path or the
     * issue's number and title, then the heading.
     */
    public function label(): string
    {
        return $this->chunk->repository->displayName().' › '.$this->chunk->heading_path;
    }

    /**
     * Where it is on the host.
     */
    public function url(): ?string
    {
        $source = $this->chunk->chunkable;

        return $source instanceof Document ? $source->url() : $source?->getAttribute('url');
    }

    /**
     * What the app opens for it: the doc, the issue or the pull request. A
     * comment opens what it was written on.
     *
     * @return array{type: string, id: int}|null
     */
    public function opens(): ?array
    {
        $source = $this->chunk->chunkable;

        if ($source instanceof Comment) {
            $source = $source->commentable;
        }

        return $source instanceof Document || $source instanceof Issue || $source instanceof PullRequest
            ? ['type' => $source->getMorphClass(), 'id' => $source->getKey()]
            : null;
    }
}
