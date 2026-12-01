<?php

namespace App\Ai\Tools;

use App\Ai\Contracts\Classified;
use App\Ai\Contracts\ReadsOutsideText;
use App\Code\SyncedText;
use App\Code\WorkText;
use App\Models\Repository;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class ListRepositories implements Classified, ReadsOutsideText, Tool
{
    public function __construct(private WorkText $text) {}

    public static function changes(): array
    {
        return [];
    }

    public function name(): string
    {
        return 'list_repositories';
    }

    public function description(): string
    {
        return 'List the GitHub repos you have a synced copy of: each with the project it belongs to (or that it is in none), whether it is private, and when it was last pushed to. '
            .'Archived repos are not listed.';
    }

    public function handle(Request $request): string
    {
        $repositories = Repository::query()->active()->with('project')->byName()->get();

        if ($repositories->isEmpty()) {
            return 'No repos are synced from GitHub yet.';
        }

        return SyncedText::wrap('repos', $repositories->map(fn (Repository $repository): string => '- '.implode(' — ', array_filter([
            $repository->displayName(),
            match (true) {
                $repository->isInProject() => "project: {$repository->project->name}",
                $repository->project !== null => "not in a project (you proposed \"{$repository->project->name}\", {$repository->project->status->value})",
                default => 'not in a project',
            },
            $repository->private ? 'private' : 'public',
            'last push '.$this->text->date($repository->pushed_at),
            $repository->description,
            $repository->url,
        ])))->implode("\n"));
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
