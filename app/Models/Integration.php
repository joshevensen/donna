<?php

namespace App\Models;

use App\Enums\IntegrationStatus;
use Database\Factories\IntegrationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A connection to an outside service. It owns the encrypted credentials for
 * that service and says whether its sync is working.
 *
 * `settings` holds what the service needs remembered between syncs. For
 * GitHub: the installations Donna has seen, by ID, each with its account and
 * whether it is allowed or ignored; and what is failing right now, by what
 * it is (a repo, an installation), which is what `status` is worked out from.
 */
#[Fillable(['service', 'status', 'settings', 'last_synced_at', 'last_error', 'last_error_at'])]
class Integration extends Model
{
    /** @use HasFactory<IntegrationFactory> */
    use HasFactory;

    public const string GITHUB = 'github';

    public const string CLAUDE_CODE = 'claude-code';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'connected',
        'settings' => '{}',
    ];

    /**
     * The GitHub integration, once `donna:github` has been run.
     */
    public static function github(): ?self
    {
        return self::query()->where('service', self::GITHUB)->first();
    }

    /**
     * The Claude Code scheduled task Donna fires code runs through, once
     * `donna:claude-code` has been run.
     */
    public static function claudeCode(): ?self
    {
        return self::query()->where('service', self::CLAUDE_CODE)->first();
    }

    /**
     * @return HasMany<Credential, $this>
     */
    public function credentials(): HasMany
    {
        return $this->hasMany(Credential::class);
    }

    /**
     * @return HasMany<Repository, $this>
     */
    public function repositories(): HasMany
    {
        return $this->hasMany(Repository::class);
    }

    /**
     * One credential's value, decrypted. Read only where it is used: to sign
     * a token or check a signature.
     */
    public function credential(string $name): ?string
    {
        return $this->credentials()->where('name', $name)->first()?->value;
    }

    /**
     * Store a credential, replacing any earlier value.
     */
    public function storeCredential(string $name, string $value): void
    {
        $this->credentials()->updateOrCreate(['name' => $name], ['value' => $value]);
    }

    /**
     * Change `settings` safely. A webhook arriving and the queue worker can
     * both be writing here at once, so the row is locked and read fresh,
     * and one never writes over the other's change with a stale copy.
     *
     * @param  callable(array<string, mixed>): array<string, mixed>  $change
     */
    public function changeSettings(callable $change): void
    {
        DB::transaction(function () use ($change): void {
            $fresh = self::query()->lockForUpdate()->findOrFail($this->id);
            $settings = $change($fresh->settings ?? []);
            $failures = collect($settings['failures'] ?? []);

            // The columns say it in one line: what failed last, and since when anything has been failing.
            $fresh->update([
                'settings' => $settings,
                'status' => $failures->isEmpty() ? IntegrationStatus::Connected : IntegrationStatus::Failing,
                'last_error' => $failures->isEmpty() ? null : $failures->sortByDesc('at')->first()['error']
                    .($failures->count() > 1 ? ' (and '.($failures->count() - 1).' more failing)' : ''),
                'last_error_at' => $failures->isEmpty() ? null : $failures->min('at'),
            ]);
        });

        $this->refresh();
    }

    /**
     * Something gave up: one repo's sync, one installation's listing. Each
     * is remembered on its own, so another one succeeding can't hide it.
     * The reason is kept short and is never a stack trace.
     *
     * @param  string  $what  What failed, as a key: "repository:12", "installation:1001".
     */
    public function markFailing(string $what, string $reason): void
    {
        $this->changeSettings(function (array $settings) use ($what, $reason): array {
            $settings['failures'][$what] = [
                'error' => Str::limit(Str::squish($reason), 500),
                'at' => $settings['failures'][$what]['at'] ?? now()->toIso8601ZuluString(),
            ];

            return $settings;
        });
    }

    /**
     * The same thing worked: its failure, if it had one, is over.
     */
    public function markHealthy(string $what): void
    {
        $this->refresh();

        if (isset($this->settings['failures'][$what])) {
            $this->changeSettings(function (array $settings) use ($what): array {
                unset($settings['failures'][$what]);

                return $settings;
            });
        }

        $this->update(['last_synced_at' => now()]);
    }

    public function isFailing(): bool
    {
        return $this->status === IntegrationStatus::Failing;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => IntegrationStatus::class,
            'settings' => 'array',
            'last_synced_at' => 'datetime',
            'last_error_at' => 'datetime',
        ];
    }
}
