<?php

namespace App\Actions;

/**
 * Finds what in a piece of text would notify a real person on GitHub: an
 * `@name` or `@org/team`, or a reference to another issue or pull request.
 * Text that does always waits for Josh's tap, whatever trust has been
 * earned. Plain pattern matching on the text that will be posted.
 */
class Pings
{
    /**
     * An @mention: not inside code, and not part of an email address or a
     * longer word. GitHub names are letters, digits and single hyphens.
     */
    private const string MENTION = '/(?<![\w@.\/-])@([a-z\d](?:[a-z\d-]{0,38})(?:\/[a-z\d][\w.-]*)?)/i';

    /**
     * Another issue or pull request: `owner/repo#12`, `#12`, `GH-12`, or a link to one.
     */
    private const array REFERENCES = [
        '/(?<![\w\/])[\w.-]+\/[\w.-]+#\d+\b/',
        '/(?<![\w&#\/])#\d+\b/',
        '/(?<![\w-])GH-\d+\b/i',
        '/https?:\/\/(?:www\.)?github\.com\/[\w.-]+\/[\w.-]+\/(?:issues|pull|discussions)\/\d+/i',
    ];

    /**
     * Everything in the text that notifies someone, as written.
     *
     * @return list<string>
     */
    public static function in(string $text): array
    {
        $text = self::withoutCode($text);
        $found = [];

        if (preg_match_all(self::MENTION, $text, $matches) > 0) {
            $found = array_map(fn (string $name): string => "@{$name}", $matches[1]);
        }

        foreach (self::REFERENCES as $pattern) {
            if (preg_match_all($pattern, $text, $matches) > 0) {
                $found = [...$found, ...$matches[0]];
            }
        }

        return array_values(array_unique($found));
    }

    /**
     * GitHub doesn't notify for anything inside a code block or backticks.
     */
    private static function withoutCode(string $text): string
    {
        $text = preg_replace('/^(```|~~~).*?^\1[^\n]*$/ms', ' ', $text) ?? $text;

        return preg_replace('/(`+)(?:(?!\1).)+?\1/s', ' ', $text) ?? $text;
    }
}
