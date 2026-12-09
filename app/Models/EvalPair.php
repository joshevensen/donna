<?php

namespace App\Models;

use App\Enums\EvalChoice;
use Database\Factories\EvalPairFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Two results of one case side by side, last run's and this one's, for Josh
 * to pick between without knowing which is which. His picks check the judge.
 */
#[Fillable(['eval_run_id', 'eval_case_id', 'a_result_id', 'b_result_id', 'current_side', 'choice', 'chosen_at'])]
class EvalPair extends Model
{
    /** @use HasFactory<EvalPairFactory> */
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
     * @return BelongsTo<EvalResult, $this>
     */
    public function a(): BelongsTo
    {
        return $this->belongsTo(EvalResult::class, 'a_result_id');
    }

    /**
     * @return BelongsTo<EvalResult, $this>
     */
    public function b(): BelongsTo
    {
        return $this->belongsTo(EvalResult::class, 'b_result_id');
    }

    /**
     * @param  Builder<EvalPair>  $query
     */
    #[Scope]
    protected function waiting(Builder $query): void
    {
        $query->whereNull('choice');
    }

    /**
     * @param  Builder<EvalPair>  $query
     */
    #[Scope]
    protected function chosen(Builder $query): void
    {
        $query->whereNotNull('choice');
    }

    /**
     * The side the judge preferred: the higher score, or a tie. Null when
     * either side has no judge score.
     */
    public function judgesChoice(): ?EvalChoice
    {
        $a = $this->a->judge_score;
        $b = $this->b->judge_score;

        if ($a === null || $b === null) {
            return null;
        }

        return match (true) {
            abs($a - $b) < 0.0001 => EvalChoice::Tie,
            $a > $b => EvalChoice::A,
            default => EvalChoice::B,
        };
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'choice' => EvalChoice::class,
            'chosen_at' => 'datetime',
        ];
    }
}
