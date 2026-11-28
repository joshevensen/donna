<?php

namespace App\Memory;

use App\Costs\CostRecorder;
use App\Enums\CostPurpose;
use App\Traces\TraceRecorder;
use Illuminate\Database\Eloquent\Model;
use Laravel\Ai\Embeddings;
use Throwable;

/**
 * The only place embeddings are generated, so each call records its Cost
 * and its Trace.
 */
class Embedder
{
    public function __construct(private CostRecorder $costs, private TraceRecorder $traces) {}

    /**
     * Embed one piece of text.
     *
     * @return list<float>
     */
    public function embed(string $text, ?Model $trigger = null): array
    {
        return $this->embedMany([$text], $trigger)[0];
    }

    /**
     * Embed one piece of text, or return null if embeddings are unavailable.
     *
     * For paths that must not fail because Voyage is down: the row is saved
     * without a vector, stays findable by full-text search, and is embedded
     * later by the EmbedMissing job.
     *
     * @return list<float>|null
     */
    public function attempt(string $text, ?Model $trigger = null): ?array
    {
        try {
            return $this->embed($text, $trigger);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * Embed several texts in a single call, or return a null for each if
     * embeddings are unavailable. The batch counterpart of attempt().
     *
     * @param  list<string>  $texts
     * @return list<list<float>|null>
     */
    public function attemptMany(array $texts, ?Model $trigger = null): array
    {
        try {
            return $this->embedMany($texts, $trigger);
        } catch (Throwable $exception) {
            report($exception);

            return array_fill(0, count($texts), null);
        }
    }

    /**
     * Embed several texts in a single call, in order.
     *
     * @param  list<string>  $texts
     * @return list<list<float>>
     */
    public function embedMany(array $texts, ?Model $trigger = null): array
    {
        if ($texts === []) {
            return [];
        }

        $config = config('donna.models.embedding');

        $started = microtime(true);

        try {
            $response = Embeddings::for($texts)
                ->dimensions($config['dimensions'])
                ->generate($config['provider'], $config['model']);
        } catch (Throwable $exception) {
            $this->traces->embedding($config['provider'], $config['model'], $texts, $config['dimensions'], null, $trigger, $exception, $this->since($started));

            throw $exception;
        }

        $provider = $response->meta->provider ?? $config['provider'];
        $model = $response->meta->model ?? $config['model'];

        $cost = $this->costs->record(
            purpose: CostPurpose::Embedding,
            provider: $provider,
            model: $model,
            inputTokens: $response->usage->inputTokens,
            trigger: $trigger,
        );

        $this->traces->embedding($provider, $model, $texts, $config['dimensions'], $cost, $trigger, time: $this->since($started));

        return $response->embeddings;
    }

    /**
     * Milliseconds since a microtime() reading.
     */
    private function since(float $started): float
    {
        return (microtime(true) - $started) * 1000;
    }
}
