<?php

namespace App\Integrations\GitHub;

/**
 * Decides which files in a repo are docs Donna keeps a copy of. Code
 * decides, from the path alone: READMEs, markdown under a `doc` or `docs`
 * folder, Orc's rules, and, in a repo that is a Claude Code plugin
 * marketplace, the plugins' markdown (which is how she knows Orc). Never
 * anything in a dependency or build folder, and never code.
 */
class DocumentPaths
{
    /**
     * Folders whose contents are somebody else's, or generated.
     */
    private const array IGNORED = ['vendor', 'node_modules', 'bower_components', '.git', 'dist', 'build'];

    /**
     * The file that makes a repo a Claude Code plugin marketplace.
     */
    public const string MARKETPLACE = '.claude-plugin/marketplace.json';

    /**
     * @param  bool  $marketplace  The repo has a `.claude-plugin/marketplace.json`.
     */
    public static function wanted(string $path, bool $marketplace = false): bool
    {
        $folders = explode('/', $path);
        $file = array_pop($folders);

        if (array_intersect($folders, self::IGNORED) !== []) {
            return false;
        }

        // README, README.md, readme.txt: with any extension or none, anywhere.
        if (strcasecmp(pathinfo($file, PATHINFO_FILENAME), 'readme') === 0) {
            return true;
        }

        if (strcasecmp(pathinfo($file, PATHINFO_EXTENSION), 'md') !== 0) {
            return false;
        }

        return array_intersect($folders, ['doc', 'docs']) !== []
            || str_starts_with($path, '.orc/decisions/')
            || ($marketplace && str_starts_with($path, 'plugins/'));
    }

    /**
     * Whether a list of the repo's paths says it is a plugin marketplace.
     *
     * @param  iterable<string>  $paths
     */
    public static function isMarketplace(iterable $paths): bool
    {
        foreach ($paths as $path) {
            if ($path === self::MARKETPLACE) {
                return true;
            }
        }

        return false;
    }
}
