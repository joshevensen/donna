<?php

namespace App\Integrations\GitHub;

use App\Code\Source\WorkingCopy;
use App\Models\Integration;
use App\Models\Repository;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Donna's copy of each synced repository's default branch, so she can read
 * all of its code: shallow (one commit), fetched with the App's
 * installation token, refreshed on a push to the default branch and by the
 * hourly catch-up, and deleted when the repository is archived or removed.
 * Nothing in it is ever run: no hooks, no LFS, no submodules.
 */
class WorkingCopies
{
    public function __construct(private Tokens $tokens) {}

    /**
     * Fetch the default branch's latest commit, cloning the first time.
     *
     * @throws RuntimeException When git fails. The message never holds the token.
     */
    public function refresh(Repository $repository): void
    {
        if (! $repository->isActive()) {
            $this->delete($repository);

            return;
        }

        $path = WorkingCopy::path($repository);
        $branch = $repository->default_branch ?: 'main';

        if (WorkingCopy::exists($repository)) {
            $this->git($repository, ['-C', $path, 'fetch', '--depth', '1', '--no-tags', 'origin', $branch]);
            $this->git($repository, ['-C', $path, 'reset', '--hard', '--quiet', 'FETCH_HEAD']);
            $this->git($repository, ['-C', $path, 'clean', '-ffdx', '--quiet']);

            return;
        }

        // Cloned beside it and moved into place, so a half-done clone is never read.
        $partial = $path.'.partial-'.Str::lower(Str::random(8));
        File::ensureDirectoryExists(WorkingCopy::root(), 0700);

        try {
            $this->git($repository, ['clone', '--depth', '1', '--single-branch', '--no-tags', '--branch', $branch, '--quiet', $this->cloneUrl($repository), $partial]);
            File::deleteDirectory($path);
            File::moveDirectory($partial, $path);
        } finally {
            File::deleteDirectory($partial);
        }
    }

    public function delete(Repository $repository): void
    {
        File::deleteDirectory(WorkingCopy::path($repository));
    }

    /**
     * Delete every copy whose repository is archived, removed or gone.
     */
    public function prune(): void
    {
        if (! File::isDirectory(WorkingCopy::root())) {
            return;
        }

        $active = Repository::query()->active()->pluck('id')->map(fn (int $id): string => (string) $id)->all();

        foreach (File::directories(WorkingCopy::root()) as $directory) {
            // A clone still in progress is its own job's to clean up.
            if (! str_contains(basename($directory), '.partial-') && ! in_array(basename($directory), $active, true)) {
                File::deleteDirectory($directory);
            }
        }
    }

    /**
     * @param  list<string>  $arguments
     */
    private function git(Repository $repository, array $arguments): void
    {
        // The token goes in by environment, never on the command line, where `ps` would show it.
        $result = Process::env([
            'GIT_TERMINAL_PROMPT' => '0',
            'GIT_LFS_SKIP_SMUDGE' => '1',
            'GIT_CONFIG_NOSYSTEM' => '1',
            'GIT_CONFIG_COUNT' => '3',
            'GIT_CONFIG_KEY_0' => 'http.extraHeader',
            'GIT_CONFIG_VALUE_0' => 'Authorization: Basic '.base64_encode('x-access-token:'.$this->token($repository)),
            'GIT_CONFIG_KEY_1' => 'core.hooksPath',
            'GIT_CONFIG_VALUE_1' => '/dev/null',
            'GIT_CONFIG_KEY_2' => 'protocol.file.allow',
            'GIT_CONFIG_VALUE_2' => 'never',
        ])->timeout(config('donna.code.git_timeout'))->run(['git', ...$arguments]);

        if ($result->failed()) {
            throw new RuntimeException("Fetching {$repository->fullName()}'s code failed: ".Str::limit(Str::squish($result->errorOutput()), 300));
        }
    }

    private function token(Repository $repository): string
    {
        $integration = $repository->integration ?? Integration::github();
        $installationId = (new Installations($integration))->forAccount($repository->owner)
            ?? throw new RuntimeException("Donna's GitHub App isn't installed on {$repository->owner} any more.");

        return $this->tokens->forInstallation($installationId);
    }

    private function cloneUrl(Repository $repository): string
    {
        return "https://github.com/{$repository->owner}/{$repository->name}.git";
    }
}
