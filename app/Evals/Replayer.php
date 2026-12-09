<?php

namespace App\Evals;

use App\Costs\CostRecorder;
use App\Enums\CostPurpose;
use App\Models\EvalRun;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Sends a case's frozen request to another model, exactly as it was sent
 * the first time but for the model, and returns what came back. It is one
 * call: a tool the model asks for is recorded and never run, so a replay
 * changes nothing anywhere. The call is a Cost (purpose `eval`, the run its
 * trigger) and writes no Trace: a replay's request is already in its case.
 *
 * It posts straight to the Messages API with the key and headers Donna's
 * agents use, because the agent layer would run the tools.
 */
class Replayer
{
    public function __construct(private CostRecorder $costs) {}

    /**
     * @param  array<string, mixed>  $request
     *
     * @throws RequestException when the API refuses the request or fails.
     */
    public function replay(array $request, string $model, EvalRun $run): Replay
    {
        $config = config('ai.providers.anthropic');

        $response = Http::baseUrl(rtrim($config['url'], '/'))
            ->withHeaders(array_filter([
                'x-api-key' => $config['key'],
                'anthropic-version' => $config['version'] ?? '2023-06-01',
                'anthropic-beta' => $config['anthropic_beta'] ?? null,
            ]))
            ->timeout(config('donna.evals.replay_timeout'))
            ->acceptJson()
            ->post('messages', $this->prepare($request, $model))
            ->throw();

        $content = collect($response->json('content') ?? []);

        $cost = $this->costs->record(
            purpose: CostPurpose::Eval,
            provider: 'anthropic',
            model: $response->json('model') ?: $model,
            inputTokens: (int) $response->json('usage.input_tokens') + (int) $response->json('usage.cache_read_input_tokens') + (int) $response->json('usage.cache_creation_input_tokens'),
            outputTokens: (int) $response->json('usage.output_tokens'),
            cacheReadTokens: (int) $response->json('usage.cache_read_input_tokens'),
            cacheWriteTokens: (int) $response->json('usage.cache_creation_input_tokens'),
            webSearchRequests: (int) $response->json('usage.server_tool_use.web_search_requests'),
            trigger: $run,
            cacheWriteOneHourTokens: (int) $response->json('usage.cache_creation.ephemeral_1h_input_tokens'),
        );

        return new Replay(
            model: $model,
            text: $content->where('type', 'text')->pluck('text')->implode(''),
            toolCalls: $content
                ->whereIn('type', ['server_tool_use', 'tool_use'])
                ->map(fn (array $block): array => ['name' => $block['name'], 'input' => $block['input'] ?? []])
                ->values()
                ->all(),
            cost: $cost,
        );
    }

    /**
     * The request as stored, for another model: no streaming, no fallback to
     * a model other than the one being scored, and no cache writes, which
     * would cost more than they save on a request sent once.
     *
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     */
    private function prepare(array $request, string $model): array
    {
        unset($request['stream'], $request['fallbacks']);

        $request['model'] = $model;

        foreach (['system', 'tools'] as $key) {
            if (is_array($request[$key] ?? null)) {
                $request[$key] = array_map($this->uncached(...), $request[$key]);
            }
        }

        $request['messages'] = array_map(function (array $turn): array {
            if (is_array($turn['content'] ?? null)) {
                $turn['content'] = array_map($this->uncached(...), $turn['content']);
            }

            return $turn;
        }, $request['messages'] ?? []);

        return $request;
    }

    private function uncached(mixed $block): mixed
    {
        if (is_array($block)) {
            unset($block['cache_control']);
        }

        return $block;
    }
}
