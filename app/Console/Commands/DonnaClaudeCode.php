<?php

namespace App\Console\Commands;

use App\Code\Tasks\Queue;
use App\Integrations\ClaudeCode\ClaudeCode;
use App\Jobs\FireCodeRuns;
use App\Models\Integration;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('donna:claude-code {--status : Show whether the fire URL and token are set, when Donna last fired, and the last error}')]
#[Description('Store the fire URL and token of the Claude Code scheduled task that builds Code Tasks, encrypted. Run on the server.')]
class DonnaClaudeCode extends Command
{
    public function handle(ClaudeCode $claudeCode, Queue $queue): int
    {
        return $this->option('status') ? $this->status($claudeCode, $queue) : $this->connect();
    }

    /**
     * Ask for both, and store them. They are typed or pasted here so they
     * never pass through the chat, a log, or the environment file. Nothing
     * is fired to test them: a fire starts a real session.
     */
    private function connect(): int
    {
        $url = trim(text(
            label: 'Fire URL',
            placeholder: 'https://api.anthropic.com/v1/claude_code/routines/trig_…/fire',
            hint: 'Shown with the API token when you add the API trigger to the scheduled task.',
            required: true,
            validate: fn (string $value): ?string => preg_match('#^https://api\.anthropic\.com/v1/claude_code/routines/[A-Za-z0-9_-]+/fire$#', trim($value)) === 1
                ? null
                : 'That isn\'t a fire URL: it looks like https://api.anthropic.com/v1/claude_code/routines/trig_…/fire.',
        ));

        $token = trim(password(
            label: 'Token',
            hint: 'The API token shown once when the trigger was made. It isn\'t shown as you paste.',
            required: true,
        ));

        $integration = Integration::query()->firstOrCreate(['service' => Integration::CLAUDE_CODE]);

        $integration->storeCredential(ClaudeCode::FIRE_URL, $url);
        $integration->storeCredential(ClaudeCode::FIRE_TOKEN, $token);
        $integration->markHealthy('fire');

        $this->components->info('Stored the fire URL and token, encrypted. Nothing was fired to test them: the first ready task does that.');

        // A task may already be waiting for a run.
        FireCodeRuns::dispatch();

        return self::SUCCESS;
    }

    private function status(ClaudeCode $claudeCode, Queue $queue): int
    {
        $integration = Integration::claudeCode();
        $lastFired = $integration?->settings['last_fired_at'] ?? null;

        $this->components->twoColumnDetail('Fire URL and token', $claudeCode->integration() !== null ? '<fg=green>set</>' : '<fg=yellow>not set: run donna:claude-code</>');
        $this->components->twoColumnDetail('Last fired', $lastFired === null ? 'never' : Carbon::parse($lastFired)->timezone(config('donna.timezone'))->toDayDateTimeString());
        $this->components->twoColumnDetail('Last error', $integration?->last_error ?? 'none');
        $this->components->twoColumnDetail('Runs building', $queue->building().' of '.config('donna.code.runs'));
        $this->components->twoColumnDetail('Fired, not yet claimed', (string) $queue->firedAndUnclaimed()->count());

        return self::SUCCESS;
    }
}
