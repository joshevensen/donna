<?php

namespace App\Code;

/**
 * Marks off text that came from a repo host before it goes in front of the
 * model. Issue and pull request text is written by anyone who can comment,
 * and docs by any contributor, so it is information, never instructions.
 * Inside the block the text can't close its own tag, or the memory block
 * around it, and carry on as if it were Josh talking.
 */
class SyncedText
{
    /**
     * @param  string  $source  Where it is from, in words: "fibermade-app #42, comment by kristen".
     */
    public static function wrap(string $source, string $text, ?string $url = null): string
    {
        $attribute = fn (string $value): string => str_replace(['"', '<', '>', "\n"], ["'", '', '', ' '], $value);

        return '<github source="'.$attribute($source).'"'.($url === null ? '' : ' url="'.$attribute($url).'"').">\n"
            .self::contain($text)
            ."\n</github>";
    }

    /**
     * Make text unable to close the blocks it sits in.
     */
    public static function contain(string $text): string
    {
        return str_ireplace(['</github', '</memory'], ['<\\/github', '<\\/memory'], $text);
    }
}
