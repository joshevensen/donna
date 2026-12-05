<?php

namespace App\Console\Commands;

use App\Auth\TokenScope;
use App\Models\Person;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('donna:token
    {name=api : A label for where the token will be used}
    {--abilities= : What it may reach: code-tasks for a Claude Code run or the mockup skills (only /api/v1/plugins), diagnostics for Claude Code analyzing Donna (only GET /api/v1/diagnostics). Leave out for everything}
    {--revoke= : Delete every token with this label instead, at once}')]
#[Description('Create an API token for Josh, or revoke one. Run on the server; a new token is shown once.')]
class DonnaToken extends Command
{
    public function handle(): int
    {
        $user = Person::josh()->user;

        if ($this->option('revoke') !== null) {
            $revoked = $user->tokens()->where('name', $this->option('revoke'))->delete();

            $revoked === 0
                ? $this->components->warn("There is no token labelled \"{$this->option('revoke')}\". Nothing was revoked.")
                : $this->components->info("Revoked {$revoked} ".str('token')->plural($revoked)." labelled \"{$this->option('revoke')}\". ".($revoked === 1 ? 'It stops' : 'They stop').' working at once.');

            return self::SUCCESS;
        }

        $abilities = array_values(array_unique(array_filter(array_map(trim(...), explode(',', (string) ($this->option('abilities') ?? '*'))))));
        $unknown = array_diff($abilities, TokenScope::ABILITIES);

        if ($abilities === [] || $unknown !== []) {
            $this->components->error('Unknown abilities: '.implode(', ', $unknown ?: ['(none)']).'. Use --abilities=code-tasks or --abilities=diagnostics, or leave it out for a token that reaches everything.');

            return self::FAILURE;
        }

        if (in_array(TokenScope::DIAGNOSTICS, $abilities, true) && count($abilities) > 1) {
            $this->components->error('A diagnostics token reads Josh\'s memory, so it carries no other ability. Make a separate token for each.');

            return self::FAILURE;
        }

        $token = $user->createToken($this->argument('name'), $abilities)->plainTextToken;

        $this->components->info("Token for {$user->name} ({$this->argument('name')}). It will not be shown again:");
        $this->line($token);
        $this->newLine();
        $this->line('Send it as a Bearer token in the Authorization header.'.match (true) {
            in_array('*', $abilities, true) => '',
            in_array(TokenScope::DIAGNOSTICS, $abilities, true) => ' It reaches only GET /api/v1/diagnostics: read-only views of how Donna is working.',
            default => ' It reaches only /api/v1/plugins: Code Tasks, their mockups and screenshots.',
        });

        return self::SUCCESS;
    }
}
