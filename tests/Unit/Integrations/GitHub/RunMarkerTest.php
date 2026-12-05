<?php

use App\Integrations\GitHub\RunMarker;
use Tests\TestCase;

uses(TestCase::class);

// phase-6.1.md, Donna's changes: a PR is linked to its Code Task from the `donna:task` marker.
it('reads the Code Task a pull request builds from its marker', function (string $body, ?int $task) {
    expect(RunMarker::taskId($body))->toBe($task);
})->with([
    'the marker' => ["<!-- donna:task 42 -->\n## Outcome", 42],
    'no number' => ["<!-- donna:task -->\n## Outcome", null],
    'another marker' => ["<!-- donna:question -->\nWhich table?", null],
    'Orc\'s old marker' => ["<!-- orc:task 42 -->\n## Outcome", null],
    'quoted further down' => ["Looks like\n<!-- donna:task 42 -->", null],
]);
