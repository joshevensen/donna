<?php

namespace App\Models;

use App\Enums\Capability;
use Database\Factories\CapabilitySettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one capability runs on now, and Josh's two numbers for choosing:
 * how far below the current model's score a cheaper one may be (`margin`),
 * and the score any model must clear (`floor`). Changed only by his word
 * or his tap.
 */
#[Fillable(['capability', 'ai_model_id', 'margin', 'floor'])]
class CapabilitySetting extends Model
{
    /** @use HasFactory<CapabilitySettingFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<AiModel, $this>
     */
    public function model(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'ai_model_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'capability' => Capability::class,
            'margin' => 'float',
            'floor' => 'float',
        ];
    }
}
