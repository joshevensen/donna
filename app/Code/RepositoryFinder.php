<?php

namespace App\Code;

use App\Memory\NameMatcher;
use App\Models\Project;
use App\Models\Repository;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finds repos by what Josh or Donna calls them. Matching is plain code: a
 * repo's own name first ("donna", or "ptrnformat/pattern-parser"), then a
 * project's name or alias, which stands for that project's repos.
 */
class RepositoryFinder
{
    /**
     * The repos a name stands for, in name order. Empty when nothing goes by it.
     *
     * @return Collection<int, Repository>
     */
    public function named(string $name): Collection
    {
        $name = trim($name);

        if ($name === '') {
            return new Collection;
        }

        $repositories = Repository::query()->active()->with('project')->orderBy('name')->get();

        $own = $repositories->filter(fn (Repository $repository): bool => NameMatcher::same($name, $repository->name)
            || NameMatcher::same($name, $repository->fullName()));

        if ($own->isNotEmpty()) {
            return $own->values();
        }

        $project = Project::query()->orderBy('id')->get()
            ->first(fn (Project $project): bool => collect($project->names())->contains(fn (string $candidate): bool => NameMatcher::same($name, $candidate)));

        return $project === null
            ? new Collection
            : $repositories->where('project_id', $project->id)->values();
    }

    /**
     * Exactly one repo by name, or a sentence saying why not.
     */
    public function one(string $name): Repository|string
    {
        $found = $this->named($name);

        return match ($found->count()) {
            0 => "There is no repo or project called \"{$name}\". list_repositories shows what there is.",
            1 => $found->first(),
            default => "\"{$name}\" is more than one repo: ".$found->map(fn (Repository $repository): string => $repository->displayName())->implode(', ').'. Say which.',
        };
    }
}
