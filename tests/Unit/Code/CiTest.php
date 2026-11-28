<?php

use App\Code\Ci;
use App\Enums\CheckStatus;
use App\Enums\CiResult;
use App\Models\Check;
use Tests\TestCase;

uses(TestCase::class);

const HEAD = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const OLD = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

/**
 * One check, as the sync stores it.
 */
function check(string $name, string $conclusion, string $sha = HEAD, string $started = '2026-11-28 16:00:00', int $id = 1): Check
{
    $running = in_array($conclusion, ['queued', 'in_progress'], true);

    return (new Check)->forceFill([
        'id' => $id,
        'sha' => $sha,
        'name' => $name,
        'status' => $running ? CheckStatus::from($conclusion) : CheckStatus::Completed,
        'conclusion' => $running ? null : $conclusion,
        'started_at' => $started,
    ]);
}

// "Is CI passing?" is code's answer, from the checks on the head commit only.
// The checks are built once the app is up: a model needs it to read a date.
it('works out a pull request\'s CI from its checks', function (array $checks, CiResult $expected) {
    expect(Ci::result($checks, HEAD))->toBe($expected);
})->with([
    'no checks at all' => [fn (): array => [], CiResult::None],
    'every check passed' => [fn (): array => [check('Tests', 'success'), check('Pint', 'success', id: 2)], CiResult::Passing],
    'skipped and neutral checks are not failures' => [fn (): array => [check('Tests', 'success'), check('Deploy', 'skipped', id: 2), check('Lint', 'neutral', id: 3)], CiResult::Passing],
    'one check failed' => [fn (): array => [check('Tests', 'failure'), check('Pint', 'success', id: 2)], CiResult::Failing],
    'a failed commit status' => [fn (): array => [check('forge/deploy', 'error')], CiResult::Failing],
    'timed out and cancelled count as failing' => [fn (): array => [check('Tests', 'timed_out'), check('Build', 'cancelled', id: 2)], CiResult::Failing],
    'still running' => [fn (): array => [check('Tests', 'in_progress'), check('Pint', 'success', id: 2)], CiResult::Running],
    'queued, nothing started' => [fn (): array => [check('Tests', 'queued')], CiResult::Running],
    'a failure beats one still running' => [fn (): array => [check('Tests', 'failure'), check('Build', 'in_progress', id: 2)], CiResult::Failing],
    // A failure from before the last push can't make a pull request look red.
    'a failure on an old head commit' => [fn (): array => [check('Tests', 'failure', OLD), check('Tests', 'success', id: 2)], CiResult::Passing],
    'only checks on an old head commit' => [fn (): array => [check('Tests', 'success', OLD)], CiResult::None],
    // Nor can a failed run that was re-run to green.
    'a failed run re-run to green' => [fn (): array => [check('Tests', 'failure', started: '2026-11-28 16:00:00'), check('Tests', 'success', started: '2026-11-28 16:10:00', id: 2)], CiResult::Passing],
    'a green run re-run and now failing' => [fn (): array => [check('Tests', 'success', started: '2026-11-28 16:00:00'), check('Tests', 'failure', started: '2026-11-28 16:10:00', id: 2)], CiResult::Failing],
    'a re-run still going' => [fn (): array => [check('Tests', 'failure', started: '2026-11-28 16:00:00'), check('Tests', 'in_progress', started: '2026-11-28 16:10:00', id: 2)], CiResult::Running],
]);
