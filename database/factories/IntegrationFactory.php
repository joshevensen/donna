<?php

namespace Database\Factories;

use App\Enums\IntegrationStatus;
use App\Models\Integration;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Integration>
 */
class IntegrationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'service' => Integration::GITHUB,
            'status' => IntegrationStatus::Connected,
            'settings' => ['installations' => []],
        ];
    }

    /**
     * With an installation Donna accepts, on the given account.
     */
    public function installed(int $installationId = 1001, string $account = 'joshevensen'): static
    {
        return $this->state(function (array $attributes) use ($installationId, $account): array {
            $installations = $attributes['settings']['installations'] ?? [];
            $installations[(string) $installationId] = ['account' => $account, 'status' => 'allowed'];

            return ['settings' => ['installations' => $installations]];
        });
    }

    /**
     * GitHub has accepted the App's write permissions on every account it is installed on.
     */
    public function writable(): static
    {
        return $this->state(function (array $attributes): array {
            $installations = array_map(fn (array $installation): array => [
                ...$installation,
                'permissions' => ['contents' => 'read', 'issues' => 'write', 'metadata' => 'read', 'pull_requests' => 'read'],
            ], $attributes['settings']['installations'] ?? []);

            return ['settings' => ['installations' => $installations]];
        });
    }

    /**
     * With the three secrets `donna:github` stores. The key is a real RSA key, made for the test.
     */
    public function withCredentials(string $webhookSecret = 'webhook-secret'): static
    {
        return $this->afterCreating(function (Integration $integration) use ($webhookSecret): void {
            $integration->storeCredential('app_id', '424242');
            $integration->storeCredential('private_key', self::privateKey());
            $integration->storeCredential('webhook_secret', $webhookSecret);
        });
    }

    /**
     * The Claude Code scheduled task, as `donna:claude-code` leaves it.
     */
    public function claudeCode(): static
    {
        return $this->state(['service' => Integration::CLAUDE_CODE])->afterCreating(function (Integration $integration): void {
            $integration->storeCredential('fire_url', 'https://api.anthropic.com/v1/claude_code/routines/trig_01abc/fire');
            $integration->storeCredential('fire_token', 'sk-ant-oat01-fire-token');
        });
    }

    /**
     * A throwaway private key, generated once per process: making one is slow.
     */
    public static function privateKey(): string
    {
        static $pem = null;

        if ($pem === null) {
            openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $pem);
        }

        return $pem;
    }
}
