<?php

use App\Actions\Pings;
use Tests\TestCase;

uses(TestCase::class);

// phase-5.md, Trust: a mention is an @name or @org/team that isn't inside code and isn't part of an
// email address; so is a reference to another issue or pull request. Text that has one always asks.
it('finds what would notify someone or link another issue, and nothing in what is really code', function (string $text, array $pings) {
    expect(Pings::in($text))->toBe($pings);
})->with([
    'plain words' => ['Looks good, shipping Tuesday.', []],
    'an @mention' => ['@sam is the export ready?', ['@sam']],
    'a team' => ['Over to @ptrnformat/maintainers for a look.', ['@ptrnformat/maintainers']],
    'an email address' => ['Send the export to josh@example.com when it is ready.', []],
    'a name in backticks' => ['Run it as `@sam` would: `php artisan import --as=@sam`.', []],
    'a name in a code block' => ["Config:\n```\nowner: @sam\n```", []],
    'another issue in this repo' => ['Same cause as #57.', ['#57']],
    'another repo\'s issue' => ['Same cause as ptrnformat/format-api#9.', ['ptrnformat/format-api#9']],
    'a link to a pull request' => ['Fixed by https://github.com/joshevensen/fibermade-app/pull/48.', ['https://github.com/joshevensen/fibermade-app/pull/48']],
    'a link whose address is an issue' => ['See [the earlier one](https://github.com/ptrnformat/format-api/issues/9).', ['https://github.com/ptrnformat/format-api/issues/9']],
    // Only what GitHub itself treats as code is left out. These look like code to a pattern, and aren't.
    'a fence inside raw HTML' => ["<div>\n```\n@sam\n```\n</div>", ['@sam']],
    'a fence line that is not one' => ["```a`b\n@sam can you look\n```", ['@sam']],
    'footnote text, indented like code' => ["See note[^1]\n\n[^1]: foo\n\n    @sam", ['@sam']],
    'a name inside an HTML comment' => ['Done. <!-- @sam -->', ['@sam']],
    // On GitHub each of these is its own piece of text, so the name after it is a mention.
    'a name after punctuation' => ['Thanks.@sam will know.', ['@sam']],
    'a name straight after bold text' => ['Thanks **all**@sam', ['@sam']],
    'a name straight after a link' => ['see [docs](https://example.com)@sam', ['@sam']],
    'a name after an accented letter' => ['café@sam', ['@sam']],
    'an issue number straight after emphasis' => ['dup of *this*#12', ['#12']],
]);

it('reads an issue\'s title as plain text: nothing in it is code', function () {
    expect(Pings::in('Get the export.', title: 'Ask `@sam` for the export'))->toBe(['@sam']);
});
