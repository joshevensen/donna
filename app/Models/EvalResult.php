<?php

namespace App\Models;

use App\Enums\EvalResultStatus;
use Database\Factories\EvalResultFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One case replayed on one model in one run: what came back, the tool calls
 * it asked for (none of them run), the checks code made, the judge's score
 * where judgment was needed, and the case's score out of 1.
 */
#[Fillable([
    'eval_run_id', 'eval_case_id', 'model', 'status', 'output', 'tool_calls', 'checks',
    'score', 'judge_score', 'judge_reason', 'error', 'usd', 'cost_id',
])]
class EvalResult extends Model
{
    /** @use HasFactory<EvalResultFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<EvalRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(EvalRun::class, 'eval_run_id');
    }

    /**
     * @return BelongsTo<EvalCase, $this>
     */
    public function case(): BelongsTo
    {
        return $this->belongsTo(EvalCase::class, 'eval_case_id');
    }

    /**
     * The replay's own Cost (the first step's, for a reply).
     *
     * @return BelongsTo<Cost, $this>
     */
    public function cost(): BelongsTo
    {
        return $this->belongsTo(Cost::class);
    }

    public function isComplete(): bool
    {
        return $this->status === EvalResultStatus::Complete;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => EvalResultStatus::class,
            'output' => 'array',
            'tool_calls' => 'array',
            'checks' => 'array',
            'score' => 'float',
            'judge_score' => 'float',
            'usd' => 'decimal:6',
        ];
    }
}
