<?php

namespace App\Actions;

use Illuminate\Support\Str;
use League\CommonMark\Extension\Footnote\FootnoteExtension;

/**
 * Finds what in a piece of text would notify a real person on GitHub: an
 * `@name` or `@org/team`, or a reference to another issue or pull request.
 * Text that does always waits for Josh's tap, whatever trust has been
 * earned. The check is code, made on the text that will be posted.
 *
 * GitHub doesn't notify for what is inside code, so code is left out. What
 * counts as code is decided by parsing the markdown, the way GitHub does,
 * and never by pattern: text that only looks like a code block (a fence
 * inside raw HTML, a fence line that isn't one, a stray backtick) is read
 * as the plain text it is. Raw HTML is read as text too, comments
 * included, so nothing can hide in it. Where this and GitHub could differ,
 * this asks.
 */
class Pings
{
    /**
     * An @mention: an `@` that doesn't follow an ASCII letter or digit
     * (which would make it an email address), then a GitHub name, or
     * `org/team`. After any other character, an accented letter included,
     * it is taken for a mention.
     */
    private const string MENTION = '/(?<![A-Za-z0-9_])@([a-z\d](?:[a-z\d-]{0,38})(?:\/[a-z\d][\w.-]*)?)/i';

    /**
     * Another issue or pull request: `owner/repo#12`, `#12`, `GH-12`, or a link to one.
     */
    private const array REFERENCES = [
        '/(?<![\w\/])[\w.-]+\/[\w.-]+#\d+\b/',
        '/(?<!\w)#\d+\b/',
        '/(?<![\w-])GH-\d+\b/i',
        '/(?<![\w.-])(?:https?:\/\/)?(?:www\.)?github\.com\/[\w.-]+\/[\w.-]+\/(?:issues|pull|discussions)\/\d+/i',
    ];

    /**
     * Everything in a comment or an issue that notifies or links someone, as written.
     *
     * @param  string  $markdown  The body, as it will be posted.
     * @param  string|null  $title  An issue's title, which is plain text: nothing in it is code.
     * @return list<string>
     */
    public static function in(string $markdown, ?string $title = null): array
    {
        $found = [];

        foreach ([...self::read($markdown), (string) $title] as $text) {
            foreach ([self::MENTION, ...self::REFERENCES] as $pattern) {
                $count = preg_match_all($pattern, $text, $matches);

                // Text that can't be read (bad encoding, a pattern giving up) is not known to be clean: it asks.
                $found = [...$found, ...($count === false ? ['text that could not be checked'] : ($pattern === self::MENTION
                    ? array_map(fn (string $name): string => "@{$name}", $matches[1])
                    : $matches[0]))];
            }
        }

        return array_values(array_unique($found));
    }

    /**
     * The text of the markdown as a reader would see it, without what is
     * really code, and the addresses its links point at.
     *
     * @return list<string>
     */
    private static function read(string $markdown): array
    {
        if (trim($markdown) === '') {
            return [];
        }

        // Raw HTML is escaped, so the only <pre> and <code> in what comes back are ones the parser made.
        // Footnotes are parsed as GitHub parses them, or their text would pass for indented code.
        $html = Str::markdown($markdown, ['html_input' => 'escape', 'allow_unsafe_links' => true, 'max_nesting_level' => 50], [new FootnoteExtension]);

        $html = preg_replace('/<pre\b[^>]*>.*?<\/pre>|<code\b[^>]*>.*?<\/code>/s', ' ', $html) ?? $html;

        preg_match_all('/\b(?:href|src)="([^"]*)"/', $html, $addresses);

        // Each tag becomes a space, never nothing: bold text followed straight by an @name is
        // two pieces of text on GitHub, and gluing them would make the name look like an email.
        $text = preg_replace('/<[^>]*>/', ' ', $html) ?? $html;

        return [
            html_entity_decode($text, ENT_QUOTES | ENT_HTML5),
            ...array_map(fn (string $address): string => html_entity_decode($address, ENT_QUOTES | ENT_HTML5), $addresses[1]),
        ];
    }
}
