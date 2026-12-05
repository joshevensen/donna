<?php

namespace App\Diagnostics;

use App\Conversation\Bubbles;
use App\Enums\CostPurpose;
use App\Models\Action;
use App\Models\Cost;
use App\Models\Message;
use App\Models\Trace;
use Illuminate\Support\Collection;

/**
 * Everything about how one reply came to be, assembled from what Donna
 * already keeps: the traces of its model calls, the retrieval snapshot, the
 * actions and the costs. Read-only; asks the model nothing.
 */
class MessageReport
{
    /**
     * @return array<string, mixed>
     */
    public function for(Message $message): array
    {
        $reply = $message->isFromDonna() ? $message : $message->reply;
        $said = $message->isFromDonna() ? $message->inReplyTo : $message;

        // Her model calls are charged and traced to the message she answered; the reply may carry some too.
        $triggerIds = array_filter([$said?->id, $reply?->id]);

        $traces = $triggerIds === [] ? new Collection : Trace::query()
            ->where('trigger_type', 'message')
            ->whereIn('trigger_id', $triggerIds)
            ->where('purpose', CostPurpose::Reply)
            ->orderBy('id')
            ->get();

        $snapshot = $reply?->retrievalSnapshot;
        $rawReply = $this->rawReply($traces, $reply);

        return [
            'message' => $said === null ? null : $this->summary($said),
            'reply' => $reply === null ? null : [...$this->summary($reply), 'status' => $reply->status->value, 'meta' => $reply->meta],
            'context' => [
                'memory_block' => $this->memoryBlock($traces->first()),
                'sources' => $reply?->meta['sources'] ?? [],
                'steps' => $traces->count(),
            ],
            'retrieval' => $snapshot === null
                ? ['recorded' => false, 'note' => "The candidates considered weren't recorded for this message: it was answered before retrieval snapshots shipped, or recording was skipped."]
                : ['recorded' => true, 'kinds' => $snapshot->data],
            'tool_calls' => $this->toolCalls($traces),
            'raw_reply' => [
                'text' => $rawReply,
                'contains_separator' => count(Bubbles::split($rawReply)) > 1,
            ],
            'actions' => $reply === null ? [] : Action::query()->where('message_id', $reply->id)->orderBy('id')->get()
                ->map(fn (Action $action): array => [
                    'id' => $action->id,
                    'type' => $action->type->value,
                    'tier' => $action->tier->value,
                    'status' => $action->status->value,
                    'summary' => $action->summary,
                    'autonomous' => $action->autonomous,
                    'error' => $action->error,
                ])->all(),
            'cost' => $this->cost($triggerIds),
        ];
    }

    /**
     * @return array{id: int, author: string, body: string, created_at: string|null}
     */
    private function summary(Message $message): array
    {
        return [
            'id' => $message->id,
            'author' => $message->author->value,
            'body' => $message->body,
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }

    /**
     * What she was given to read: the last user turn of the first model call
     * is the memory block followed by what Josh said.
     */
    private function memoryBlock(?Trace $first): ?string
    {
        $turn = collect($first?->request['messages'] ?? [])->where('role', 'user')->last();

        return $turn === null ? null : $this->text($turn['content'] ?? '');
    }

    /**
     * What the model wrote last, before anything was done to it, so a `---`
     * she wrote is visible even where it was cut into bubbles.
     *
     * @param  Collection<int, Trace>  $traces
     */
    private function rawReply(Collection $traces, ?Message $reply): string
    {
        $text = $this->text($traces->last()?->response['content'] ?? '');

        return $text !== '' ? $text : (string) $reply?->body;
    }

    /**
     * Every tool she called, in order, with its input and what came back.
     * A client tool's result is in the next call's request; the provider's
     * own tools (web search) carry theirs in the response.
     *
     * @param  Collection<int, Trace>  $traces
     * @return list<array{step: int|null, name: string, input: mixed, result?: mixed, error?: string}>
     */
    private function toolCalls(Collection $traces): array
    {
        $calls = [];

        foreach ($traces->values() as $index => $trace) {
            $results = $this->toolResults($traces->get($index + 1));

            $uses = collect($trace->response['content'] ?? [])->where('type', 'tool_use');

            foreach ($uses as $use) {
                $calls[] = array_filter([
                    'step' => $trace->step,
                    'name' => $use['name'] ?? 'unknown',
                    'input' => $use['input'] ?? [],
                    'result' => $results[$use['id'] ?? ''] ?? null,
                ], fn (mixed $value): bool => $value !== null);
            }

            if ($uses->isEmpty()) {
                foreach ($trace->tool_calls ?? [] as $call) {
                    $calls[] = ['step' => $trace->step, ...$call];
                }
            }
        }

        return $calls;
    }

    /**
     * The tool results the next call carried, keyed by the call they answer.
     *
     * @return array<string, mixed>
     */
    private function toolResults(?Trace $next): array
    {
        $last = collect($next?->request['messages'] ?? [])->last();
        $blocks = is_array($last['content'] ?? null) ? $last['content'] : [];

        return collect($blocks)
            ->where('type', 'tool_result')
            ->mapWithKeys(fn (array $block): array => [($block['tool_use_id'] ?? '') => $block['content'] ?? null])
            ->all();
    }

    /**
     * The words in a message's content: a plain string, or its text blocks.
     */
    private function text(mixed $content): string
    {
        if (is_string($content)) {
            return $content;
        }

        return collect(is_array($content) ? $content : [])
            ->where('type', 'text')
            ->pluck('text')
            ->implode("\n");
    }

    /**
     * @param  list<int>  $triggerIds
     * @return array{usd: string, input_tokens: int, output_tokens: int, calls: int}
     */
    private function cost(array $triggerIds): array
    {
        $costs = $triggerIds === [] ? new Collection : Cost::query()->where('trigger_type', 'message')->whereIn('trigger_id', $triggerIds)->get();

        return [
            'usd' => number_format((float) $costs->sum('usd'), 6, '.', ''),
            'input_tokens' => (int) $costs->sum('input_tokens'),
            'output_tokens' => (int) $costs->sum('output_tokens'),
            'calls' => $costs->count(),
        ];
    }
}
