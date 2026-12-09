<?php

namespace App\Models;

use App\Enums\Capability;
use App\Enums\CapabilityFit;
use Carbon\CarbonInterface;
use Database\Factories\AiModelCapabilityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One model for one capability: whether Josh lets it be tried there (with
 * the proposal's reason), and its latest score and cost per case, copied
 * from the eval run that measured them.
 */
#[Fillable(['ai_model_id', 'capability', 'fit', 'recommended', 'reason', 'score', 'cost_per_case_usd', 'eval_run_id', 'scored_at'])]
class AiModelCapability extends Model
{
    /** @use HasFactory<AiModelCapabilityFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<AiModel, $this>
     */
    public function model(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'ai_model_id');
    }

    /**
     * @return BelongsTo<EvalRun, $this>
     */
    public function evalRun(): BelongsTo
    {
        return $this->belongsTo(EvalRun::class);
    }

    /**
     * It has a score measured since the given moment.
     */
    public function scoredSince(CarbonInterface $since): bool
    {
        return $this->score !== null && $this->scored_at !== null && $this->scored_at->gte($since);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'capability' => Capability::class,
            'fit' => CapabilityFit::class,
            'recommended' => 'boolean',
            'score' => 'float',
            'cost_per_case_usd' => 'decimal:6',
            'scored_at' => 'datetime',
        ];
    }
}
