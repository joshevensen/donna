<?php

namespace App\Evals;

use App\Enums\CostPurpose;
use App\Enums\ExtractionRunStatus;
use App\Extraction\ExtractionRequests;
use App\Models\ExtractionRun;
use App\Models\Fact;
use App\Models\Message;
use App\Models\Trace;
use Illuminate\Support\Collection;

/**
 * Copies what a case replays out of the traces of the call that made it:
 * the request exactly as it was sent, the model that answered, what it
 * answered, and its token counts for the estimate. Traces are pruned; a
 * case keeps its copy for good. One whose traces are already gone is made
 * without a request and is never replayed.
 *
 * Each method returns the case's attributes.
 */
class Freezer
{
    /**
     * A reply: its first step (what she chose to do) and, when it took more
     * than one, its last (what she said, given the tool results as they were).
     *
     * @return array<string, mixed>
     */
    public function reply(Message $reply): array
    {
        $traces = Trace::query()
            ->with('cost')
            ->where('purpose', CostPurpose::Reply)
            ->whereMorphedTo('trigger', $reply->inReplyTo)
            ->whereNull('error')
            ->whereNotNull('request')
            ->oldest('id')
            ->get();

        $first = $traces->first();
        $last = $traces->last();

        if ($first === null) {
            return $this->unreplayable(['text' => $reply->body, 'tool_calls' => []]);
        }

        $steps = $first->is($last) ? collect([$first]) : collect([$first, $last]);

        return [
            'requests' => array_filter(['first' => $first->request, 'last' => $first->is($last) ? null : $last->request]),
            'original_model' => $last->model,
            'original_output' => [
                'text' => self::text($last->response) ?? $reply->body,
                'tool_calls' => $first->tool_calls ?? [],
            ],
            ...$this->tokens($steps),
            'replayable' => true,
        ];
    }

    /**
     * Tagging an exchange: the tagger's request, and the topics it gave.
     *
     * @return array<string, mixed>
     */
    public function tagging(Message $message): array
    {
        $trace = Trace::query()
            ->with('cost')
            ->where('purpose', CostPurpose::Tagging)
            ->whereMorphedTo('trigger', $message)
            ->whereNull('error')
            ->whereNotNull('request')
            ->latest('id')
            ->first();

        $topics = ['topics' => $message->topics()->orderBy('topics.id')->pluck('name')->all()];

        if ($trace === null) {
            return $this->unreplayable($topics);
        }

        return [
            'requests' => ['request' => $trace->request],
            'original_model' => $trace->model,
            'original_output' => $topics,
            ...$this->tokens(collect([$trace])),
            'replayable' => true,
        ];
    }

    /**
     * A fact extraction wrote: the request for the day it came from, as the
     * Messages API takes it (the batch keeps it in its own shape).
     *
     * @return array<string, mixed>
     */
    public function extraction(Fact $fact): array
    {
        $statement = ['statement' => $fact->statement];
        $message = $fact->sourceMessage;
        $trace = $message === null ? null : $this->extractionTrace($message);

        if ($trace === null) {
            return $this->unreplayable($statement);
        }

        $sent = $trace->request;

        return [
            'requests' => ['request' => [
                'model' => $sent['model'],
                'max_tokens' => $sent['max_tokens'],
                'system' => $sent['system'],
                'messages' => $sent['messages'],
                'output_config' => ['effort' => $sent['effort'], 'format' => ['type' => 'json_schema', 'schema' => $sent['schema']]],
            ]],
            'request_hash' => hash('sha256', "extraction:{$trace->id}"),
            'original_model' => $trace->model,
            'original_output' => $statement,
            ...$this->tokens(collect([$trace])),
            'replayable' => true,
        ];
    }

    private function extractionTrace(Message $message): ?Trace
    {
        $run = ExtractionRun::query()
            ->where('status', ExtractionRunStatus::Applied)
            ->where('window_end', '>=', $message->created_at)
            ->oldest('window_end')
            ->first();

        if ($run === null) {
            return null;
        }

        $date = $message->created_at->copy()->timezone(config('donna.timezone'))->toDateString();

        return Trace::query()
            ->with('cost')
            ->whereMorphedTo('trigger', $run)
            ->where('invocation_id', ExtractionRequests::customId($date))
            ->whereNull('error')
            ->whereNotNull('request')
            ->first();
    }

    /**
     * The text of a Messages API response, when the trace kept it.
     *
     * @param  array<string, mixed>|null  $response
     */
    public static function text(?array $response): ?string
    {
        $text = collect($response['content'] ?? [])
            ->filter(fn (mixed $block): bool => is_array($block) && ($block['type'] ?? null) === 'text')
            ->pluck('text')
            ->implode('');

        return $text === '' ? null : $text;
    }

    /**
     * What the replayed steps cost in tokens the first time, for estimating a run.
     *
     * @param  Collection<int, Trace>  $steps
     * @return array{input_tokens: int, output_tokens: int}
     */
    private function tokens(Collection $steps): array
    {
        return [
            'input_tokens' => (int) $steps->sum(fn (Trace $trace): int => $trace->cost->input_tokens ?? 0),
            'output_tokens' => (int) $steps->sum(fn (Trace $trace): int => $trace->cost->output_tokens ?? 0),
        ];
    }

    /**
     * @param  array<string, mixed>  $output
     * @return array<string, mixed>
     */
    private function unreplayable(array $output): array
    {
        return ['requests' => null, 'original_output' => $output, 'input_tokens' => 0, 'output_tokens' => 0, 'replayable' => false];
    }
}
