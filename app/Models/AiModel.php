<?php

namespace App\Models;

use App\Enums\AiModelStatus;
use App\Enums\Capability;
use App\Enums\CapabilityFit;
use Database\Factories\AiModelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * One chat model in the catalog: what Anthropic says of it (from the daily
 * sync) and what Josh decided (its price, and where it may be tried). Its
 * scores are on `capabilities`. Named so as not to collide with Eloquent's.
 */
#[Fillable([
    'provider', 'model_id', 'display_name', 'status', 'retires_at', 'api_capabilities',
    'input', 'cache_write', 'cache_write_1h', 'cache_read', 'output', 'long_context', 'priced_at',
    'first_seen_at', 'new_noted_at', 'leaving_noted_at',
])]
class AiModel extends Model
{
    /** @use HasFactory<AiModelFactory> */
    use HasFactory;

    /**
     * Cache writes cost these multiples of the input rate when Josh gives no rate of his own (Anthropic's: 5 minutes, one hour, and a read).
     */
    public const array CACHE_MULTIPLIERS = ['cache_write' => 1.25, 'cache_write_1h' => 2.0, 'cache_read' => 0.1];

    /**
     * @return HasMany<AiModelCapability, $this>
     */
    public function capabilities(): HasMany
    {
        return $this->hasMany(AiModelCapability::class);
    }

    /**
     * Its row for one capability, when it has one.
     */
    public function capability(Capability $capability): ?AiModelCapability
    {
        return $this->capabilities->firstWhere('capability', $capability);
    }

    public function isPriced(): bool
    {
        return $this->priced_at !== null && $this->input !== null && $this->output !== null;
    }

    /**
     * Whether it may be assigned to, or evaluated for, a capability: priced, approved for it, and not retired.
     */
    public function canBeUsedFor(Capability $capability): bool
    {
        return $this->isPriced()
            && $this->status !== AiModelStatus::Retired
            && $this->capability($capability)?->fit === CapabilityFit::Approved;
    }

    /**
     * Why it can't be used for a capability, in plain words, or null when it can.
     */
    public function whyNotFor(Capability $capability): ?string
    {
        $fit = $this->capability($capability)?->fit;

        return match (true) {
            ! $this->isPriced() => "{$this->name()} has no price yet. Ask Josh for it (input and output per million tokens) and save it with model_price first.",
            $this->status === AiModelStatus::Retired => "{$this->name()} is retired: Anthropic no longer serves it.",
            $fit === CapabilityFit::Rejected => "Josh rejected {$this->name()} for {$capability->value}.",
            $fit !== CapabilityFit::Approved => "{$this->name()} isn't approved for {$capability->value} yet. Josh approves it with model_fit first.",
            default => null,
        };
    }

    /**
     * The per-million rates that apply to a request of the given prompt size, or null without a price.
     *
     * @return array{input: float, cache_write: float, cache_write_1h: float, cache_read: float, output: float}|null
     */
    public function rates(int $inputTokens = 0): ?array
    {
        if (! $this->isPriced()) {
            return null;
        }

        $longContext = $this->long_context;

        if ($longContext !== null && $inputTokens > (int) $longContext['threshold']) {
            return self::card($longContext);
        }

        return self::card($this->only(['input', 'cache_write', 'cache_write_1h', 'cache_read', 'output']));
    }

    /**
     * @param  array<string, mixed>  $rates
     * @return array{input: float, cache_write: float, cache_write_1h: float, cache_read: float, output: float}
     */
    private static function card(array $rates): array
    {
        $input = (float) $rates['input'];

        return [
            'input' => $input,
            'cache_write' => (float) ($rates['cache_write'] ?? $input * self::CACHE_MULTIPLIERS['cache_write']),
            'cache_write_1h' => (float) ($rates['cache_write_1h'] ?? $input * self::CACHE_MULTIPLIERS['cache_write_1h']),
            'cache_read' => (float) ($rates['cache_read'] ?? $input * self::CACHE_MULTIPLIERS['cache_read']),
            'output' => (float) $rates['output'],
        ];
    }

    /**
     * What Josh calls it: the display name when Anthropic gave one.
     */
    public function name(): string
    {
        return $this->display_name ?? $this->model_id;
    }

    /**
     * Find a model by its ID as a call or the Models API reports it. A dated
     * ID such as "claude-sonnet-5-5-20261001" matches its undated row; a new
     * model whose ID only starts like an old one ("claude-sonnet-5-7") doesn't.
     *
     * @param  Builder<AiModel>  $query
     */
    #[Scope]
    protected function matching(Builder $query, string $modelId): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('model_id', $modelId)
            ->orWhereRaw("? ~ ('^' || model_id || '-[0-9]{8}$')", [$modelId]))
            ->orderByRaw('length(model_id) desc');
    }

    /**
     * Find one by what Josh or Donna called it: the ID, a dated ID, or the
     * name ("Haiku 5.5", "claude haiku 5.5").
     */
    public static function named(string $name): ?self
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', Str::lower($name)), '-');

        foreach (array_unique([trim($name), $slug, "claude-{$slug}"]) as $candidate) {
            $model = self::query()->matching($candidate)->with('capabilities')->first();

            if ($model !== null) {
                return $model;
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AiModelStatus::class,
            'retires_at' => 'datetime',
            'api_capabilities' => 'array',
            'input' => 'decimal:6',
            'cache_write' => 'decimal:6',
            'cache_write_1h' => 'decimal:6',
            'cache_read' => 'decimal:6',
            'output' => 'decimal:6',
            'long_context' => 'array',
            'priced_at' => 'datetime',
            'first_seen_at' => 'datetime',
            'new_noted_at' => 'datetime',
            'leaving_noted_at' => 'datetime',
        ];
    }
}
