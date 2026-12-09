<?php

namespace App\Evals;

/**
 * A case's score out of 1, with the checks code made on the way and the
 * judge's part where judgment was needed (its 1 to 5, scaled to 0 to 1).
 */
final readonly class Score
{
    /**
     * @param  array<string, mixed>  $checks
     */
    public function __construct(
        public float $score,
        public array $checks = [],
        public ?float $judgeScore = null,
        public ?string $judgeReason = null,
    ) {}

    /**
     * The overlap of two sets of names, out of 1 (two empty sets agree).
     *
     * @param  list<string>  $expected
     * @param  list<string>  $got
     */
    public static function overlap(array $expected, array $got): float
    {
        $expected = array_values(array_unique(array_map(fn (string $name): string => mb_strtolower(trim($name)), $expected)));
        $got = array_values(array_unique(array_map(fn (string $name): string => mb_strtolower(trim($name)), $got)));

        $union = count(array_unique([...$expected, ...$got]));

        return $union === 0 ? 1.0 : count(array_intersect($expected, $got)) / $union;
    }
}
