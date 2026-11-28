<?php

namespace App\Models;

use App\Enums\IntegrationStatus;
use Database\Factories\IntegrationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A connection to an outside service. It owns the encrypted credentials for
 * that service and says whether its sync is working.
 *
 * `settings` holds what the service needs remembered between syncs. For
 * GitHub: the installations Donna has seen, by ID, each with its account and
 * whether it is allowed or ignored.
 */
#[Fillable(['service', 'status', 'settings', 'last_synced_at', 'last_error', 'last_error_at'])]
class Integration extends Model
{
    /** @use HasFactory<IntegrationFactory> */
    use HasFactory;

    public const string GITHUB = 'github';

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
     * A sync finished: whatever was wrong before is over.
     */
    public function markSynced(): void
    {
        $this->update([
            'status' => IntegrationStatus::Connected,
            'last_synced_at' => now(),
            'last_error' => null,
            'last_error_at' => null,
        ]);
    }

    /**
     * A sync gave up. The reason is kept short and is never a stack trace.
     */
    public function markFailing(string $reason): void
    {
        $this->update([
            'status' => IntegrationStatus::Failing,
            'last_error' => Str::limit(Str::squish($reason), 500),
            'last_error_at' => now(),
        ]);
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
