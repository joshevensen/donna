<?php

use App\Code\Tasks\Spec;

// phase-6.md, The spec: `code_task.ready` is refused while Open questions has an item.
it('finds what is still open under the Open questions heading', function (string $spec, array $open) {
    expect(Spec::openQuestions($spec))->toBe($open);
})->with([
    'absent' => ["## Goal\n\nShip it.\n", []],
    'empty' => ["## Open questions\n\n## Out of scope\n\n- Billing\n", []],
    'says none' => ["## Open questions\n\nNone.\n", []],
    'list items' => ["## Open questions\n\n- Which store?\n* What about refunds?\n1. Who signs off?\n\n## Out of scope\n- Billing\n", ['Which store?', 'What about refunds?', 'Who signs off?']],
    'a sentence' => ["### Open questions:\nWe don't know the rate limit yet.\n", ["We don't know the rate limit yet."]],
    'a subheading stays inside' => ["## Open questions\n### Data\n- Keep history?\n# Next\n- not this\n", ['Keep history?']],
    'a lookalike heading in a code block' => ["## Goal\n```\n## Open questions\n- not real\n```\n", []],
]);
