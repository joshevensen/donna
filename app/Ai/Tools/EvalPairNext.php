<?php

namespace App\Ai\Tools;

use App\Ai\Contracts\EvalTool;
use App\Evals\Review;
use App\Models\EvalPair;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class EvalPairNext implements EvalTool, Tool
{
    public function __construct(private Review $review) {}

    public static function changes(): array
    {
        return [];
    }

    public function name(): string
    {
        return 'eval_pair_next';
    }

    public function description(): string
    {
        return 'The next blind pair: two replies to the same message, A and B, from different runs. Show both exactly as given and ask Josh which is better, or a tie. Nobody is told which run wrote which.';
    }

    public function handle(Request $request): string
    {
        $pair = $this->review->nextPair();

        if ($pair === null) {
            return 'No blind pairs are waiting.';
        }

        $left = EvalPair::query()->waiting()->whereKeyNot($pair->id)->count();

        return implode("\n\n", [
            "Pair {$pair->id}. He said:\n".($pair->case?->message?->inReplyTo?->body ?? $pair->case?->expected['said'] ?? '(gone)'),
            "A:\n".($pair->a->output['text'] ?? ''),
            "B:\n".($pair->b->output['text'] ?? ''),
            'Record his pick with eval_record (pair and choice a, b or tie).',
            "{$left} more ".($left === 1 ? 'pair waits' : 'pairs wait').' after this one.',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
