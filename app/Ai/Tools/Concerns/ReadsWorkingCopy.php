<?php

namespace App\Ai\Tools\Concerns;

use App\Code\RepositoryFinder;
use App\Code\Source\WorkingCopy;
use App\Code\SyncedText;
use App\Models\Repository;

/**
 * What the code tools share: finding the repository, and a path inside
 * Donna's copy of it that can't lead out of it, into `.git`, or into a
 * dependency folder.
 */
trait ReadsWorkingCopy
{
    /**
     * The repository, or what to tell her when there isn't one to read.
     */
    private function workingCopy(string $name): Repository|string
    {
        $repository = resolve(RepositoryFinder::class)->repository($name);

        if (is_string($repository)) {
            return $repository;
        }

        return WorkingCopy::exists($repository)
            ? $repository
            : "You don't have a copy of {$repository->displayName()}'s code yet. It is fetched after the repo's next push, or at the hourly catch-up.";
    }

    /**
     * The path inside the copy as a clean relative path, or null when it
     * would lead outside it or somewhere never read.
     */
    private function safePath(Repository $repository, ?string $path): ?string
    {
        $relative = trim(str_replace('\\', '/', (string) $path), '/ ');

        if ($relative === '' || $relative === '.') {
            return '';
        }

        $segments = explode('/', $relative);

        if (array_intersect($segments, ['..', '.', '']) !== [] || array_intersect($segments, config('donna.code.skipped_folders')) !== []) {
            return null;
        }

        // A symlink could point anywhere: what it resolves to must still be inside the copy.
        $root = realpath(WorkingCopy::path($repository));
        $full = realpath($root.'/'.$relative);

        if ($root === false || $full === false || ! str_starts_with($full, $root.'/')) {
            return null;
        }

        return substr($full, strlen($root) + 1);
    }

    private function where(Repository $repository, string $path): string
    {
        return $repository->displayName().($path === '' ? '' : ' › '.SyncedText::inline($path));
    }

    private function blobUrl(Repository $repository, string $path): ?string
    {
        return $repository->url === null ? null : rtrim($repository->url, '/').'/blob/'.($repository->default_branch ?: 'main').'/'.implode('/', array_map(rawurlencode(...), explode('/', $path)));
    }
}
