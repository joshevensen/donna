<?php

namespace App\Memory;

use App\Models\Fact;
use App\Models\File;
use App\Models\FileChunk;
use App\Models\Message;
use App\Models\Repository;
use App\Models\SourceChunk;
use Illuminate\Database\Eloquent\Builder;

/**
 * Hybrid retrieval: the nearest rows by embedding and the best rows by
 * full-text rank, merged with reciprocal rank fusion.
 */
class HybridSearch
{
    /**
     * A tsquery matching any word of the text rather than all of them: a
     * whole chat message is the query, and no past message contains every
     * word of it.
     */
    private const string ANY_WORD_QUERY = "replace(plainto_tsquery('english', ?)::text, '&', '|')::tsquery";

    /**
     * Score complete messages against the text. What was said in eval mode is never found.
     *
     * @param  list<float>|null  $embedding
     * @param  list<int>  $exceptIds
     */
    public function messages(string $text, ?array $embedding, array $exceptIds = []): Matches
    {
        return $this->search(Message::query()->complete()->outsideEval()->whereKeyNot($exceptIds), $text, $embedding);
    }

    /**
     * Score active facts against the text.
     *
     * @param  list<float>|null  $embedding
     */
    public function facts(string $text, ?array $embedding): Matches
    {
        return $this->search(Fact::query()->active(), $text, $embedding);
    }

    /**
     * Score the chunks of kept files against the text. A file that is
     * deleted or no longer kept contributes nothing.
     *
     * Unlike messages and facts, a chunk has to be near the message in
     * meaning to count at all: a chunk is hundreds of tokens, and a long
     * one shares a word or two with almost anything Josh says, so without
     * a floor a few unrelated ones went into every prompt. Its words then
     * only decide the order. When the message has no embedding (embeddings
     * were down) words are all there is, and they are used alone.
     *
     * @param  bool  $nearOnly  False for a search she asked for herself (`recall`), where anything matching is wanted.
     * @param  list<float>|null  $embedding
     * @param  list<int>  $exceptFileIds
     */
    public function chunks(string $text, ?array $embedding, array $exceptFileIds = [], bool $nearOnly = true): Matches
    {
        return $this->search(
            FileChunk::query()
                ->whereIn('file_id', File::query()->kept()->select('id'))
                ->whereNotIn('file_id', $exceptFileIds),
            $text,
            $embedding,
            $nearOnly ? config('donna.context.chunk_max_distance') : null,
        );
    }

    /**
     * Score the chunks of synced repo text (docs, issues, pull requests and
     * comments) against the text. A repo that is archived, or that Donna
     * can no longer see, contributes nothing; nor does anything removed on
     * the host, whose chunks are gone. The same floor on meaning applies as
     * for kept files, for the same reason.
     *
     * @param  bool  $nearOnly  False for a search she asked for herself (`recall`).
     * @param  list<float>|null  $embedding
     */
    public function sources(string $text, ?array $embedding, bool $nearOnly = true): Matches
    {
        return $this->search(
            SourceChunk::query()->whereIn('repository_id', Repository::query()->active()->select('id')),
            $text,
            $embedding,
            $nearOnly ? config('donna.context.chunk_max_distance') : null,
        );
    }

    /**
     * @param  Builder<Message>|Builder<Fact>|Builder<FileChunk>|Builder<SourceChunk>  $query
     * @param  list<float>|null  $embedding
     * @param  float|null  $maxDistance  Leave out rows further than this by meaning, when there is a meaning to compare.
     */
    private function search(Builder $query, string $text, ?array $embedding, ?float $maxDistance = null): Matches
    {
        $candidates = config('donna.context.search_candidates');

        $byMeaning = $embedding === null ? [] : (clone $query)
            ->whereNotNull('embedding')
            ->when($maxDistance !== null, fn (Builder $query) => $query->whereVectorDistanceLessThan('embedding', $embedding, $maxDistance))
            ->orderByVectorDistance('embedding', $embedding)
            ->limit($candidates)
            ->pluck('id')
            ->all();

        $byWords = trim($text) === '' ? [] : (clone $query)
            ->when($maxDistance !== null && $embedding !== null, fn (Builder $query) => $query
                ->whereNotNull('embedding')
                ->whereVectorDistanceLessThan('embedding', $embedding, $maxDistance))
            ->whereRaw('search @@ '.self::ANY_WORD_QUERY, [$text])
            ->orderByRaw('ts_rank_cd(search, '.self::ANY_WORD_QUERY.') desc', [$text])
            ->orderByDesc('id')
            ->limit($candidates)
            ->pluck('id')
            ->all();

        return new Matches(RankFusion::fuse([$byMeaning, $byWords], config('donna.context.rrf_k')), $byMeaning, $byWords);
    }
}
