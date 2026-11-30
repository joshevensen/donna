<?php

namespace App\Actions;

use Illuminate\Support\Str;

/**
 * Finds what in a piece of text would notify a real person on GitHub: an
 * `@name` or `@org/team`, or a reference to another issue or pull request.
 * Text that does always waits for Josh's tap, whatever trust has been
 * earned. The check is code, made on the text that will be posted.
 *
 * GitHub doesn't notify for what is inside code, so code is left out. What
 * counts as code is decided by parsing the markdown, the way GitHub does,
 * and never by pattern: text that only looks like a code block (a fence
 * inside raw HTML, a fence that isn't closed, a stray backtick) is read as
 * the plain text it is. Raw HTML is read as text too, comments included,
 * so nothing can hide in it. Where this and GitHub could differ, this asks.
 */
class Pings
{
    /**
     * An @mention: an `@` that doesn't follow a letter or digit (which
     * would make it an email address), then a GitHub name, or `org/team`.
     */
    private const string MENTION = '/(?<![\p{L}\p{N}_])@([a-z\d](?:[a-z\d-]{0,38})(?:\/[a-z\d][\w.-]*)?)/iu';

    /**
     * Another issue or pull request: `owner/repo#12`, `#12`, `GH-12`, or a link to one.
     */
    private const array REFERENCES = [
        '/(?<![\w\/])[\w.-]+\/[\w.-]+#\d+\b/',
        '/(?<![\w&\/])#\d+\b/',
        '/(?<![\w-])GH-\d+\b/i',
        '/https?:\/\/(?:www\.)?github\.com\/[\w.-]+\/[\w.-]+\/(?:issues|pull|discussions)\/\d+/i',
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
            if (preg_match_all(self::MENTION, $text, $matches) > 0) {
                $found = [...$found, ...array_map(fn (string $name): string => "@{$name}", $matches[1])];
            }

            foreach (self::REFERENCES as $pattern) {
                if (preg_match_all($pattern, $text, $matches) > 0) {
                    $found = [...$found, ...$matches[0]];
                }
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
        $html = Str::markdown($markdown, ['html_input' => 'escape', 'allow_unsafe_links' => true, 'max_nesting_level' => 50]);

        $html = preg_replace('/<pre\b[^>]*>.*?<\/pre>|<code\b[^>]*>.*?<\/code>/s', ' ', $html) ?? $html;

        preg_match_all('/\b(?:href|src)="([^"]*)"/', $html, $addresses);

        return [
            html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5),
            ...array_map(fn (string $address): string => html_entity_decode($address, ENT_QUOTES | ENT_HTML5), $addresses[1]),
        ];
    }
}
