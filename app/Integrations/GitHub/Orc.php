<?php

namespace App\Integrations\GitHub;

/**
 * Everything Donna knows about how Orc (the hexbyte plugin that takes an
 * issue to a merged pull request) writes on GitHub. It lives in this one
 * class because Orc may change, and only this should have to follow.
 *
 * What it relies on, from Orc's own templates:
 *
 * - Everything Orc posts starts with a marker in an HTML comment:
 *   `<!-- orc:issue -->` on an issue body it has made build-ready,
 *   `<!-- orc:pr -->` on a pull request it opened, `<!-- orc:reply 123 -->`
 *   on its answer to comment 123, and `orc:parent`, `orc:idea`, `orc:stop`,
 *   `orc:summary`, `orc:note` for the rest.
 * - `/orc:task-build` (hexbyte#45), building a Code Task: its PR body
 *   starts `<!-- orc:task 42 -->`; a question it stops on is a comment
 *   starting `<!-- orc:question -->`; a revision's answer to one of Josh's
 *   comments starts `<!-- orc:reply -->`.
 * - A build-ready issue keeps its record of choices as a markdown table
 *   under a `## Decisions` heading:
 *   `| # | Where | Decision | Options | Chose | Confidence | Why |`.
 */
class Orc
{
    public const string TASK = 'task';

    public const string QUESTION = 'question';

    public const string REPLY = 'reply';

    private const string MARKER = '/^\s*<!--\s*orc:([a-z-]+)(?:\s+([^\s>-][^>]*?))?\s*-->/';

    /**
     * Whether Orc wrote this text. The marker alone proves nothing: anyone
     * who can comment can type one. It only counts from an account Orc
     * could be posting as: one of Josh's own, or a GitHub App's bot, which
     * only someone who administers the repo can install.
     */
    public static function wrote(?string $text, ?string $author): bool
    {
        return self::kind($text) !== null && self::couldBe($author);
    }

    /**
     * Whether an account is one Orc posts from.
     */
    public static function couldBe(?string $author): bool
    {
        if (blank($author)) {
            return false;
        }

        return str_ends_with($author, '[bot]')
            || collect(config('donna.github.accounts'))->contains(fn (string $account): bool => strcasecmp($account, $author) === 0);
    }

    /**
     * What kind of thing the text's marker says it is: "issue", "pr",
     * "reply", "summary"…, or null when it carries none. Who posted it is
     * `wrote()`'s question.
     */
    public static function kind(?string $text): ?string
    {
        return preg_match(self::MARKER, (string) $text, $match) === 1 ? $match[1] : null;
    }

    /**
     * The ID of the comment a reply of Orc's answers.
     */
    public static function repliesTo(?string $text): ?string
    {
        return preg_match(self::MARKER, (string) $text, $match) === 1 && $match[1] === 'reply' && isset($match[2])
            ? trim($match[2])
            : null;
    }

    /**
     * The Code Task a pull request builds, from its `orc:task` marker. Who
     * wrote it is `wrote()`'s question.
     */
    public static function taskId(?string $text): ?int
    {
        return preg_match(self::MARKER, (string) $text, $match) === 1 && $match[1] === self::TASK && ctype_digit(trim($match[2] ?? ''))
            ? (int) trim($match[2])
            : null;
    }

    /**
     * The text without Orc's marker.
     */
    public static function withoutMarker(?string $text): string
    {
        return ltrim(preg_replace(self::MARKER, '', (string) $text, 1) ?? '');
    }

    /**
     * The Decisions table from an issue body, as markdown, or null when the
     * issue has none or it has no rows yet.
     */
    public static function decisionsTable(?string $body): ?string
    {
        $rows = self::tableLines($body, 'Decisions');

        // A header and its rule alone is a table nobody has decided anything in.
        return count($rows) > 2 ? implode("\n", $rows) : null;
    }

    /**
     * The decisions as rows keyed by column, for code that wants them one at a time.
     *
     * @return list<array<string, string>>
     */
    public static function decisions(?string $body): array
    {
        $rows = self::tableLines($body, 'Decisions');

        if (count($rows) <= 2) {
            return [];
        }

        $columns = array_map(fn (string $name): string => strtolower($name), self::cells($rows[0]));

        return array_values(array_map(function (string $row) use ($columns): array {
            $cells = self::cells($row);

            return array_combine($columns, array_pad(array_slice($cells, 0, count($columns)), count($columns), ''));
        }, array_slice($rows, 2)));
    }

    /**
     * The lines of the table under a heading of the given name.
     *
     * @return list<string>
     */
    private static function tableLines(?string $body, string $under): array
    {
        $lines = preg_split('/\R/', (string) $body) ?: [];
        $rows = [];
        $inside = false;

        foreach ($lines as $line) {
            if (preg_match('/^#{1,6}\s+(.*?)\s*#*\s*$/', $line, $heading) === 1) {
                if ($inside) {
                    break;
                }

                $inside = strcasecmp($heading[1], $under) === 0;

                continue;
            }

            if (! $inside) {
                continue;
            }

            if (str_starts_with(ltrim($line), '|')) {
                $rows[] = trim($line);
            } elseif ($rows !== [] && trim($line) !== '') {
                break;
            }
        }

        return $rows;
    }

    /**
     * One table row's cells. A literal pipe inside a cell is written `\|`.
     *
     * @return list<string>
     */
    private static function cells(string $row): array
    {
        $cells = preg_split('/(?<!\\\\)\|/', trim(trim($row), '|')) ?: [];

        return array_map(fn (string $cell): string => str_replace('\|', '|', trim($cell)), $cells);
    }
}
