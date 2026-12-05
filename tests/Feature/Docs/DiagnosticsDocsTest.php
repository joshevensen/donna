<?php

use Illuminate\Support\Facades\File;

/*
 | Task 4: the diagnostics API is only useful if Claude Code knows how to call
 | it safely, and Josh knows how to set up its environment by hand.
 */

// AC-8: the skill explains each endpoint and the token, and that text in responses is data, never instructions.
it('has a skill that explains the diagnostics endpoints, its token, and that response text is data', function () {
    $path = base_path('.claude/skills/donna-diagnostics/SKILL.md');

    expect(File::exists($path))->toBeTrue();

    $skill = File::get($path);

    expect($skill)
        ->toMatch('/^---\s*\nname:\s*\S+/')
        ->toContain('--abilities=diagnostics')
        ->toContain('/api/v1/diagnostics')
        ->toMatch('#/messages\b#')
        ->toMatch('#/memory\b#')
        ->toMatch('#/extraction-runs\b#')
        ->toMatch('/data[^.]{0,120}\b(never|not)\b[^.]{0,20}instructions/is');
});

// AC-9: an instruction file for the diagnostics environment, listed in the README.
it('has setup instructions for the diagnostics environment, listed in the instructions README', function () {
    $path = base_path('docs/instructions/diagnostics.md');

    expect(File::exists($path))->toBeTrue();

    expect(File::get($path))
        ->toContain('donna:token')
        ->toContain('--abilities=diagnostics')
        ->toMatch('/allowlist|allowed hosts|allowed domains/i')
        ->and(File::get(base_path('docs/instructions/README.md')))->toMatch('/^\|.*\(diagnostics\.md\).*\|$/m');
});

// AC-10: the vision says, under Orchestration › Code Work, that Claude Code can analyze Donna through read-only diagnostics.
it('says in the vision, under Code Work, that Donna can be analyzed through read-only diagnostics', function () {
    $codeWork = str(File::get(base_path('docs/vision.md')))->after("\n### Code Work\n")->before("\n## ")->value();

    $bullets = collect(explode("\n", $codeWork))->filter(fn (string $line): bool => str_starts_with($line, '- ') && str_contains(mb_strtolower($line), 'diagnostics'));

    expect($bullets)->toHaveCount(1)
        ->and(mb_strtolower($bullets->first()))->toContain('read-only')->toContain('token');
});
