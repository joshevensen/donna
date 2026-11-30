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

        $repositories = Repository::query()->active()->with('project')->byName()->get();

        $own = $repositories->filter(fn (Repository $repository): bool => NameMatcher::same($name, $repository->name)
            || NameMatcher::same($name, $repository->fullName()));

        if ($own->isNotEmpty()) {
            return $own->values();
        }

        // Only a project Josh tracks stands for its repos: a proposal's or a dropped project's name doesn't.
        $project = Project::query()->tracked()->orderBy('id')->get()
            ->first(fn (Project $project): bool => collect($project->names())->contains(fn (string $candidate): bool => NameMatcher::same($name, $candidate)));

        return $project === null
            ? new Collection
            : $repositories->where('project_id', $project->id)->values();
    }

    /**
     * Every repo a name could stand for, taken as widely as it can be: a
     * repo of that name, the repos of a tracked project of that name, and
     * every repo on an account of that name. For tightening, where
     * covering more than was meant costs nothing.
     *
     * @return Collection<int, Repository>
     */
    public function everything(string $name): Collection
    {
        $name = trim($name);

        if ($name === '') {
            return new Collection;
        }

        $repositories = Repository::query()->active()->with('project')->byName()->get();

        $projects = Project::query()->tracked()->get()
            ->filter(fn (Project $project): bool => collect($project->names())->contains(fn (string $candidate): bool => NameMatcher::same($name, $candidate)))
            ->modelKeys();

        return $repositories->filter(fn (Repository $repository): bool => NameMatcher::same($name, $repository->name)
            || NameMatcher::same($name, $repository->fullName())
            || strcasecmp($name, $repository->owner) === 0
            || in_array($repository->project_id, $projects, true))->values();
    }

    /**
     * One repo by its own name, never through a project: "donna", or
     * "owner/name" when two accounts have a repo of the same name. A
     * sentence when there is none, or the bare name fits more than one.
     */
    public function repository(string $name): Repository|string
    {
        $name = trim($name);
        $repositories = Repository::query()->active()->with('project')->byName()->get();

        $exact = $repositories->first(fn (Repository $repository): bool => NameMatcher::same($name, $repository->fullName()));

        if ($exact !== null) {
            return $exact;
        }

        $found = $repositories->filter(fn (Repository $repository): bool => NameMatcher::same($name, $repository->name))->values();

        return match ($found->count()) {
            0 => "There is no repo called \"{$name}\". list_repositories shows what there is.",
            1 => $found->first(),
            default => "More than one repo is called \"{$name}\": ".$found->map(fn (Repository $repository): string => $repository->fullName())->implode(', ').'. Say which, as owner/name.',
        };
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
