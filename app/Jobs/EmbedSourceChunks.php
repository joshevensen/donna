<?php

namespace App\Jobs;

use App\Memory\Embedder;
use App\Models\SourceChunk;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Embeds the chunks of synced repo text that have no vector yet, a batch at
 * a time, so a sync never makes one embedding call per issue. A chunk
 * without a vector is still found by full-text search; this is what lets it
 * be found by meaning too.
 *
 * A backfill leaves thousands of chunks, so one run does a bounded number
 * of batches and then starts the next. If embeddings are down it stops, and
 * the hourly EmbedMissing picks the rest up.
 */
class EmbedSourceChunks implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /**
     * How long a run waiting in the queue holds its place, so a burst of webhooks queues one run, not fifty.
     */
    public int $uniqueFor = 300;

    public function handle(Embedder $embedder): void
    {
        $size = config('donna.files.embed_batch');

        for ($batch = 0; $batch < config('donna.github.embed_batches_per_run'); $batch++) {
            $chunks = SourceChunk::query()->with('repository')->whereNull('embedding')->oldest('id')->limit($size)->get();

            if ($chunks->isEmpty()) {
                return;
            }

            $embeddings = $embedder->attemptMany($chunks->map(fn (SourceChunk $chunk): string => $chunk->embeddingText())->all());

            // Embeddings are down: full-text search still finds these, and they are tried again later.
            if ($embeddings[0] === null) {
                return;
            }

            foreach ($chunks->values() as $index => $chunk) {
                $chunk->update(['embedding' => $embeddings[$index]]);
            }
        }

        if (SourceChunk::query()->whereNull('embedding')->exists()) {
            self::dispatch()->delay(5);
        }
    }
}
