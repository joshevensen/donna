<?php

namespace App\Integrations\GitHub;

use App\Models\Integration;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * How Donna proves who she is to GitHub. She signs a short-lived JWT with
 * the App's private key, and trades it for an installation token that lasts
 * an hour. The token is cached encrypted and is never stored anywhere else,
 * logged, or shown.
 */
class Tokens
{
    /**
     * A JWT that identifies the App itself, good for a few minutes.
     *
     * @param  string|null  $appId  Given, with the key, to check credentials that aren't saved yet.
     */
    public function appJwt(?string $appId = null, ?string $privateKey = null): string
    {
        $integration = Integration::github();

        $appId ??= $integration?->credential('app_id');
        $privateKey ??= $integration?->credential('private_key');

        if (blank($appId) || blank($privateKey)) {
            throw new RuntimeException('GitHub is not set up yet: run `php artisan donna:github`.');
        }

        $now = now()->getTimestamp();

        // Issued a minute ago, in case this server's clock runs ahead of GitHub's.
        $unsigned = $this->encode(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$this->encode([
            'iat' => $now - 60,
            'exp' => $now + 540,
            'iss' => $appId,
        ]);

        $key = openssl_pkey_get_private($privateKey);

        if ($key === false || ! openssl_sign($unsigned, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The GitHub App\'s private key could not be used to sign.');
        }

        return $unsigned.'.'.$this->base64Url($signature);
    }

    /**
     * A token for one installation, from the cache or freshly traded for.
     */
    public function forInstallation(int $installationId): string
    {
        $cached = Cache::get($this->cacheKey($installationId));

        if (is_string($cached)) {
            return Crypt::decryptString($cached);
        }

        $response = $this->asApp()
            ->post("/app/installations/{$installationId}/access_tokens")
            ->throw()
            ->json();

        // Kept until five minutes before GitHub stops honouring it.
        Cache::put(
            $this->cacheKey($installationId),
            Crypt::encryptString($response['token']),
            CarbonImmutable::parse($response['expires_at'])->subMinutes(5),
        );

        return $response['token'];
    }

    /**
     * Drop a cached token GitHub has stopped accepting.
     */
    public function forget(int $installationId): void
    {
        Cache::forget($this->cacheKey($installationId));
    }

    /**
     * A request signed as the App itself, for the few endpoints about the App.
     */
    public function asApp(?string $appId = null, ?string $privateKey = null): PendingRequest
    {
        return self::request()->withToken($this->appJwt($appId, $privateKey));
    }

    /**
     * What every request to GitHub has in common.
     */
    public static function request(): PendingRequest
    {
        return Http::baseUrl(config('donna.github.api'))
            ->timeout(config('donna.github.timeout'))
            ->withUserAgent('Donna')
            ->withHeaders([
                'Accept' => 'application/vnd.github+json',
                'X-GitHub-Api-Version' => '2022-11-28',
            ]);
    }

    private function cacheKey(int $installationId): string
    {
        return "github:installation-token:{$installationId}";
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function encode(array $claims): string
    {
        return $this->base64Url(json_encode($claims, JSON_THROW_ON_ERROR));
    }

    private function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
