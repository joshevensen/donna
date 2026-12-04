<?php

namespace App\Code\Source;

use App\Models\Repository;
use Illuminate\Support\Facades\File;

/**
 * Where Donna's copy of a repository's default branch lives on her server,
 * and what code can tell from it. Fetched and refreshed by the GitHub
 * integration; read here and by the code tools. Never written by Donna.
 */
class WorkingCopy
{
    public static function root(): string
    {
        return rtrim(config('donna.code.working_copies'), '/');
    }

    public static function path(Repository $repository): string
    {
        return self::root().'/'.$repository->id;
    }

    public static function exists(Repository $repository): bool
    {
        return File::isDirectory(self::path($repository).'/.git');
    }

    /**
     * Whether the repository has CI: workflow files in its working copy.
     * Null when there is no working copy to tell from.
     */
    public static function hasCi(Repository $repository): ?bool
    {
        if (! self::exists($repository)) {
            return null;
        }

        return File::glob(self::path($repository).'/.github/workflows/*.{yml,yaml}', GLOB_BRACE) !== [];
    }
}
