<?php

namespace App\Code\Tasks;

/**
 * Reads a Code Task's spec, which is markdown in the sections phase-6.md
 * lists. Only what code needs: whether Open questions still has an item.
 */
class Spec
{
    /**
     * Words that say the section is empty rather than holding a question.
     */
    private const array NOTHING = ['none', 'none yet', 'none open', 'n/a', 'na', 'nothing', '-', '—'];

    /**
     * The items still under the spec's "Open questions" heading. An absent
     * section, an empty one, or one that only says "None." has none. Every
     * list item counts, and so does any other line of text: a question
     * written as a sentence is still a question.
     *
     * @return list<string>
     */
    public static function openQuestions(?string $markdown): array
    {
        $lines = preg_split('/\R/u', (string) $markdown) ?: [];
        $inside = false;
        $level = 0;
        $fence = false;
        $items = [];

        foreach ($lines as $line) {
            if (preg_match('/^\s*(```|~~~)/', $line) === 1) {
                $fence = ! $fence;

                if ($inside) {
                    $items[] = trim($line);
                }

                continue;
            }

            if (! $fence && preg_match('/^(#{1,6})\s+(.*?)\s*#*\s*$/', $line, $heading) === 1) {
                if ($inside && strlen($heading[1]) <= $level) {
                    break;
                }

                if (! $inside && strcasecmp(rtrim($heading[2], ':'), 'Open questions') === 0) {
                    [$inside, $level] = [true, strlen($heading[1])];
                }

                continue;
            }

            if (! $inside) {
                continue;
            }

            $text = trim(preg_replace('/^\s*(?:[-*+]|\d+[.)])\s+(?:\[[ xX]\]\s+)?/', '', $line) ?? '');
            $bare = mb_strtolower(rtrim(trim($text, " *_`\t"), '.'));

            if ($text === '' || in_array($bare, self::NOTHING, true) || preg_match('/^<!--.*-->$/', $text) === 1) {
                continue;
            }

            $items[] = $text;
        }

        return array_values(array_filter($items, fn (string $item): bool => $item !== '' && ! preg_match('/^(```|~~~)/', $item)));
    }
}
