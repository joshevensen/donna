<?php

namespace App\Integrations\ClaudeCode;

use App\Models\Integration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Claude Code's cloud scheduled task, through its API trigger: the one
 * way Donna starts a code run. A fire starts a full session on the Max
 * subscription, so it is only ever sent when the queue has a task for it.
 *
 * The fire URL and its token are Credentials of the `claude-code`
 * Integration, written only by `donna:claude-code`.
 */
class ClaudeCode
{
    public const string FIRE_URL = 'fire_url';

    public const string FIRE_TOKEN = 'fire_token';

    /**
     * The integration, once `donna:claude-code` has stored both credentials.
     */
    public function integration(): ?Integration
    {
        $integration = Integration::claudeCode();

        return $integration !== null && $integration->credentials()->whereIn('name', [self::FIRE_URL, self::FIRE_TOKEN])->count() === 2
            ? $integration
            : null;
    }

    /**
     * Start a run, with a hint of the task it should take. The run gets its
     * task from Donna's API whatever the hint says.
     *
     * @throws FireFailed When the trigger refused the fire or couldn't be reached.
     */
    public function fire(Integration $integration, string $text): void
    {
        try {
            $response = Http::withToken((string) $integration->credential(self::FIRE_TOKEN))
                ->withHeaders([
                    'anthropic-version' => config('donna.code.claude_code.version'),
                    'anthropic-beta' => config('donna.code.claude_code.beta'),
                ])
                ->timeout(config('donna.code.claude_code.timeout'))
                ->acceptJson()
                ->post((string) $integration->credential(self::FIRE_URL), ['text' => $text]);
        } catch (ConnectionException $exception) {
            throw new FireFailed('The scheduled task couldn\'t be reached: '.Str::limit($exception->getMessage(), 200));
        }

        if ($response->failed()) {
            throw new FireFailed("The scheduled task refused the fire: {$response->status()}".match ($response->status()) {
                401, 403 => ' (the fire token is wrong or was regenerated: run donna:claude-code again)',
                404 => ' (the fire URL is wrong, or the scheduled task was deleted: run donna:claude-code again)',
                429 => ' (too many fires, or the usage window is spent)',
                default => '',
            }.'. '.Str::limit(Str::squish((string) ($response->json('error.message') ?? '')), 200));
        }
    }
}
