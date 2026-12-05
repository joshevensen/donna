<?php

namespace App\Integrations\GitHub;

/**
 * The markers Donna's build runs (`/donna-run:build`, in `plugins/`) put on
 * what they post, and the only place that reads them:
 *
 * - the PR body starts `<!-- donna:task 42 -->`, which links the PR to
 *   Code Task 42;
 * - a question the run stops on is a comment starting `<!-- donna:question -->`;
 * - a revision's answer to one of Josh's comments starts
 *   `<!-- donna:reply 123 -->`.
 *
 * Runs post as Josh, so a marker only counts from an account Orc could be
 * posting as (`Orc::couldBe()`): one of his own, or a GitHub App's bot.
 */
class RunMarker
{
    public const string TASK = 'task';

    public const string QUESTION = 'question';

    public const string REPLY = 'reply';

    private const string MARKER = '/^\s*<!--\s*donna:([a-z-]+)(?:\s+([^\s>-][^>]*?))?\s*-->/';

    /**
     * Whether a run wrote this text. The marker alone proves nothing:
     * anyone who can comment can type one.
     */
    public static function wrote(?string $text, ?string $author): bool
    {
        return self::kind($text) !== null && Orc::couldBe($author);
    }

    /**
     * What the marker says the text is: "task", "question", "reply", or
     * null when it carries none. Who posted it is `wrote()`'s question.
     */
    public static function kind(?string $text): ?string
    {
        return preg_match(self::MARKER, (string) $text, $match) === 1 ? $match[1] : null;
    }

    /**
     * The Code Task a pull request builds, from its `donna:task` marker.
     */
    public static function taskId(?string $text): ?int
    {
        return preg_match(self::MARKER, (string) $text, $match) === 1 && $match[1] === self::TASK && ctype_digit(trim($match[2] ?? ''))
            ? (int) trim($match[2])
            : null;
    }

    /**
     * The ID of the comment a run's reply answers.
     */
    public static function repliesTo(?string $text): ?string
    {
        return preg_match(self::MARKER, (string) $text, $match) === 1 && $match[1] === self::REPLY && isset($match[2])
            ? trim($match[2])
            : null;
    }

    /**
     * The text without the marker.
     */
    public static function withoutMarker(?string $text): string
    {
        return ltrim(preg_replace(self::MARKER, '', (string) $text, 1) ?? '');
    }
}
