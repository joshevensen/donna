<?php

namespace App\Traces;

use App\Ai\Contracts\TracksCost;
use App\Enums\CostPurpose;
use App\Extraction\BatchRequest;
use App\Extraction\BatchResult;
use App\Models\Cost;
use App\Models\ExtractionRun;
use App\Models\Trace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Laravel\Ai\Events\StepCompleted;
use Laravel\Ai\Events\StepFailed;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Responses\Data\ProviderToolCall;
use Laravel\Ai\Responses\Data\ToolCall;
use Throwable;

/**
 * The one place a Trace row is written. Every model call ends up here once,
 * next to its Cost, so what was sent and what came back can be queried.
 */
class TraceRecorder
{
    /**
     * One step of an agent run that came back.
     */
    public function step(StepCompleted $event, Cost $cost): Trace
    {
        $response = $event->response;

        return Trace::create([
            ...$this->agentCall($event->agent, $event->invocationId, $event->stepNumber, $event->time),
            'provider' => $event->provider->name(),
            'model' => $cost->model,
            'cost_id' => $cost->id,
            'request' => $this->requestBody($response->raw),
            // Without a raw body (a faked agent), the SDK's own reading of it.
            'response' => $response->raw?->json() ?? $response->toArray(),
            'tool_calls' => $this->toolCalls($response) ?: null,
        ]);
    }

    /**
     * One step of an agent run that threw. Nothing was billed, so there is no Cost.
     */
    public function failedStep(StepFailed $event): Trace
    {
        $raw = $this->failedResponse($event->exception);

        return Trace::create([
            ...$this->agentCall($event->agent, $event->invocationId, $event->stepNumber, $event->time),
            'provider' => $event->provider->name(),
            'model' => $event->model,
            'request' => $this->requestBody($raw),
            'response' => $raw?->json(),
            'error' => $this->describe($event->exception),
        ]);
    }

    /**
     * One embeddings call. The vectors are left out: they are long and say
     * nothing a person can read.
     *
     * @param  list<string>  $texts
     */
    public function embedding(string $provider, string $model, array $texts, int $dimensions, ?Cost $cost, ?Model $trigger, ?Throwable $failure = null, ?float $time = null): Trace
    {
        return Trace::create([
            'purpose' => CostPurpose::Embedding,
            'provider' => $provider,
            'model' => $model,
            'trigger_type' => $trigger?->getMorphClass(),
            'trigger_id' => $trigger?->getKey(),
            'cost_id' => $cost?->id,
            'request' => ['input' => $texts, 'dimensions' => $dimensions],
            'response' => $cost === null ? null : ['embeddings' => count($texts), 'input_tokens' => $cost->input_tokens],
            'error' => $failure === null ? null : $this->describe($failure),
            'duration_ms' => $time === null ? null : (int) round($time),
        ]);
    }

    /**
     * Each request of a submitted batch, waiting for its result.
     *
     * @param  list<BatchRequest>  $requests
     */
    public function batchSubmitted(ExtractionRun $run, string $provider, array $requests): void
    {
        foreach ($requests as $request) {
            Trace::create([
                'purpose' => CostPurpose::Extraction,
                'provider' => $provider,
                'model' => $request->model,
                'trigger_type' => $run->getMorphClass(),
                'trigger_id' => $run->getKey(),
                'invocation_id' => $request->customId,
                'request' => [
                    'model' => $request->model,
                    'max_tokens' => $request->maxTokens,
                    'effort' => $request->effort,
                    'system' => $request->system,
                    'messages' => [['role' => 'user', 'content' => $request->prompt]],
                    'schema' => $request->schema,
                ],
            ]);
        }
    }

    /**
     * A batched request's result, onto the trace written when it was submitted.
     */
    public function batchResult(ExtractionRun $run, BatchResult $result, ?Cost $cost): void
    {
        Trace::query()
            ->whereMorphedTo('trigger', $run)
            ->where('invocation_id', $result->customId)
            ->first()
            ?->update(array_filter([
                'model' => $result->model,
                'cost_id' => $cost?->id,
                'response' => ['output' => $result->output],
                'error' => $result->error,
            ], fn (mixed $value): bool => $value !== null));
    }

    /**
     * @return array<string, mixed>
     */
    private function agentCall(object $agent, string $invocationId, int $step, float $time): array
    {
        $trigger = $agent instanceof TracksCost ? $agent->costTrigger() : null;

        return [
            'purpose' => $agent instanceof TracksCost ? $agent->costPurpose() : CostPurpose::Reply,
            'trigger_type' => $trigger?->getMorphClass(),
            'trigger_id' => $trigger?->getKey(),
            'invocation_id' => $invocationId,
            'step' => $step,
            'duration_ms' => (int) round($time),
        ];
    }

    /**
     * The JSON body exactly as it was sent, when the HTTP client kept it.
     *
     * @return array<string, mixed>|null
     */
    private function requestBody(?Response $raw): ?array
    {
        $body = $raw?->transferStats?->getRequest()->getBody();

        if ($body === null) {
            return null;
        }

        $decoded = json_decode((string) $body, associative: true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Every tool the step called, in order, with what it was asked and, for
     * the provider's own tools, the error code if it failed. Client tools'
     * results are in the next step's request.
     *
     * @return list<array{name: string, input: mixed, error?: string}>
     */
    private function toolCalls(StepResponse $response): array
    {
        $errors = collect($response->providerToolCalls)
            ->reject(fn (ProviderToolCall $call): bool => $call->type === 'server_tool_use')
            ->mapWithKeys(fn (ProviderToolCall $call): array => [$call->id => $call->data['content']['error_code'] ?? null])
            ->filter();

        $server = collect($response->providerToolCalls)
            ->filter(fn (ProviderToolCall $call): bool => $call->type === 'server_tool_use')
            ->map(fn (ProviderToolCall $call): array => array_filter([
                'name' => $call->data['name'] ?? 'unknown',
                'input' => $call->data['input'] ?? [],
                'error' => $errors[$call->id] ?? null,
            ], fn (mixed $value): bool => $value !== null));

        $client = collect($response->toolCalls)->map(fn (ToolCall $call): array => [
            'name' => $call->name,
            'input' => $call->arguments,
        ]);

        return [...$server->values(), ...$client->values()];
    }

    /**
     * The HTTP response behind a failure. The SDK wraps the client's
     * exception in its own (overloaded, rate limited), so look down the chain.
     */
    private function failedResponse(Throwable $exception): ?Response
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof RequestException) {
                return $current->response;
            }
        }

        return null;
    }

    private function describe(Throwable $exception): string
    {
        return str($exception::class.': '.$exception->getMessage())->limit(2000)->value();
    }
}
