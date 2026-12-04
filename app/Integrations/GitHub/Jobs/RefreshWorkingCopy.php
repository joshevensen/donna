<?php

namespace App\Integrations\GitHub\Jobs;

use App\Integrations\GitHub\WorkingCopies;
use App\Models\Repository;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Brings Donna's copy of one repository's default branch up to date.
 */
class RefreshWorkingCopy implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable, SyncsGitHub;

    public function __construct(public int $repositoryId) {}

    public function uniqueId(): string
    {
        return (string) $this->repositoryId;
    }

    /**
     * Two git processes must not work in the same folder at once.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("working-copy:{$this->repositoryId}"))->releaseAfter(30)->expireAfter(config('donna.code.git_timeout') + 60)];
    }

    public function handle(WorkingCopies $copies): void
    {
        $repository = Repository::query()->with('integration')->find($this->repositoryId);

        if ($repository !== null) {
            $copies->refresh($repository);
        }

        $this->healthy();
    }

    protected function failureKey(): string
    {
        return "working-copy:{$this->repositoryId}";
    }

    protected function failureLabel(): string
    {
        $name = Repository::query()->find($this->repositoryId)?->fullName() ?? 'a repo';

        return "Fetching {$name}'s code failed";
    }
}
