<?php

namespace App\Enums;

/**
 * A pull request's CI, worked out by code from the checks on its current
 * head commit: never a model's opinion.
 */
enum CiResult: string
{
    case Passing = 'passing';
    case Failing = 'failing';
    case Running = 'running';
    case None = 'none';

    /**
     * The word Donna and the app use for it.
     */
    public function label(): string
    {
        return match ($this) {
            self::Passing => 'CI passing',
            self::Failing => 'CI failing',
            self::Running => 'CI running',
            self::None => 'no CI',
        };
    }
}
