<?php

namespace App\Code;

use App\Models\Document;
use App\Models\Issue;
use App\Models\PullRequest;
use App\Models\Repository;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Matches what Josh types after `/issue` and `/doc` to rows, in code. The
 * rules live here once, for the web app's commands and for Donna's tools.
 *
 * The repo is a repo's name, or a project's name or alias for that
 * project's repos. A doc is its path, then its file name, then any path
 * that contains what was typed.
 */
class Lookup
{
    /**
     * The most matches worth offering as a list to choose from.
     */
    private const int CHOICES = 10;

    public function __construct(private RepositoryFinder $repositories) {}

    /**
     * `/issue {repo} {number}`: the issue or pull request with that number.
     *
     * @return array{matches: list<array{type: string, id: int, title: string, repository: string}>, message: string|null}
     */
    public function issue(string $repo, int $number): array
    {
        $repositories = $this->repositories->named($repo);

        if ($repositories->isEmpty()) {
            return $this->answer([], $this->unknown($repo));
        }

        $byId = $repositories->keyBy('id');
        $ids = $repositories->modelKeys();

        $found = collect([
            ...Issue::query()->present()->whereIn('repository_id', $ids)->where('number', $number)->get(),
            ...PullRequest::query()->whereIn('repository_id', $ids)->where('number', $number)->get(),
        ])->sortBy(fn (Issue|PullRequest $item): string => $byId[$item->repository_id]->name)->values();

        if ($found->isEmpty()) {
            $latest = max(
                (int) Issue::query()->present()->whereIn('repository_id', $ids)->max('number'),
                (int) PullRequest::query()->whereIn('repository_id', $ids)->max('number'),
            );

            return $this->answer([], "There's no #{$number} in {$this->names($repositories)}.".($latest > 0 ? " The latest is #{$latest}." : ''));
        }

        return $this->answer(
            $found->map(fn (Issue|PullRequest $item): array => [
                'type' => $item->getMorphClass(),
                'id' => $item->id,
                'title' => "#{$item->number} {$item->title}",
                'repository' => $byId[$item->repository_id]->displayName(),
            ])->all(),
            $found->count() > 1 ? "#{$number} is in ".Number::spell($found->count()).' repos. Which one?' : null,
        );
    }

    /**
     * `/doc {repo} {path or name}`.
     *
     * @return array{matches: list<array{type: string, id: int, title: string, repository: string}>, message: string|null}
     */
    public function doc(string $repo, string $query): array
    {
        $found = $this->documents($repo, $query);

        if (is_string($found)) {
            return $this->answer([], $this->unknown($repo));
        }

        if ($found->isEmpty()) {
            return $this->answer([], "There's no doc called \"{$query}\" in {$this->names($this->repositories->named($repo))}.");
        }

        $count = $found->count();
        $shown = $found->take(self::CHOICES);

        return $this->answer(
            $shown->map(fn (Document $document): array => [
                'type' => 'document',
                'id' => $document->id,
                'title' => $document->path,
                'repository' => $document->repository->displayName(),
            ])->values()->all(),
            match (true) {
                $count === 1 => null,
                $count > self::CHOICES => "{$count} docs match. Here are the first ".self::CHOICES.'. Which one?',
                default => Str::ucfirst(Number::spell($count)).' docs match. Which one?',
            },
        );
    }

    /**
     * The docs a name stands for in a repo or a project's repos, or a
     * sentence when nothing goes by the repo's name.
     *
     * @return Collection<int, Document>|string
     */
    public function documents(string $repo, string $query): Collection|string
    {
        $repositories = $this->repositories->named($repo);

        if ($repositories->isEmpty()) {
            return "There is no repo or project called \"{$repo}\". list_repositories shows what there is.";
        }

        $byId = $repositories->keyBy('id');
        $query = mb_strtolower(trim($query, " \t/"));

        $documents = Document::query()
            ->present()
            ->whereIn('repository_id', $repositories->modelKeys())
            ->orderBy('path')
            ->get()
            ->each(fn (Document $document) => $document->setRelation('repository', $byId[$document->repository_id]))
            ->sortBy(fn (Document $document): string => $document->repository->name.'/'.$document->path)
            ->values();

        // The path as written, then the file's name with or without its extension, then anything containing it.
        foreach ([
            fn (Document $document): bool => mb_strtolower($document->path) === $query,
            fn (Document $document): bool => mb_strtolower($document->name()) === $query || mb_strtolower(basename($document->path)) === $query,
            fn (Document $document): bool => $query !== '' && str_contains(mb_strtolower($document->path), $query),
        ] as $rule) {
            $matched = $documents->filter($rule)->values();

            if ($matched->isNotEmpty()) {
                return $matched;
            }
        }

        return new Collection;
    }

    /**
     * Every doc path in a repo or a project's repos, for saying what there is.
     *
     * @return Collection<int, string>
     */
    public function documentPaths(string $repo): Collection
    {
        return Document::query()
            ->present()
            ->whereIn('repository_id', $this->repositories->named($repo)->modelKeys())
            ->orderBy('path')
            ->pluck('path');
    }

    private function unknown(string $repo): string
    {
        return "I don't have a repo or project called \"{$repo}\". /repos lists them.";
    }

    /**
     * @param  Collection<int, Repository>  $repositories
     */
    private function names(Collection $repositories): string
    {
        return $repositories->map(fn (Repository $repository): string => $repository->displayName())->join(', ', ' or ');
    }

    /**
     * @param  list<array{type: string, id: int, title: string, repository: string}>  $matches
     * @return array{matches: list<array{type: string, id: int, title: string, repository: string}>, message: string|null}
     */
    private function answer(array $matches, ?string $message): array
    {
        return ['matches' => $matches, 'message' => $message];
    }
}
