<?php

namespace App\Ai\Tools;

use App\Ai\Contracts\Classified;
use App\Ai\Contracts\ReadsOutsideText;
use App\Code\RepositoryFinder;
use App\Code\SyncedText;
use App\Code\WorkFinder;
use App\Code\WorkText;
use App\Models\Issue;
use App\Models\PullRequest;
use App\Models\Repository;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class FindWork implements Classified, ReadsOutsideText, Tool
{
    public function __construct(
        private RepositoryFinder $repositories,
        private WorkFinder $finder,
        private WorkText $text,
    ) {}

    public static function changes(): array
    {
        return [];
    }

    public function name(): string
    {
        return 'find_work';
    }

    public function description(): string
    {
        return 'Search the issues and pull requests synced from Josh\'s GitHub repos, with filters: repo or project, open or closed, label, milestone (by name, or due before a date), '
            .'assignee, author, and words in the title or description. Returns numbers, titles, states and links, newest change first. '
            .'Use it for "what\'s left before January 25?" (due_before), "what\'s assigned to me?", "which issues are labelled bug?". Then read_issue for the one you need.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate([
            'repository' => ['nullable', 'string', 'max:255'],
            'kind' => ['nullable', Rule::in(['issue', 'pull_request', 'any'])],
            'state' => ['nullable', Rule::in(['open', 'closed', 'merged', 'all'])],
            'label' => ['nullable', 'string', 'max:255'],
            'milestone' => ['nullable', 'string', 'max:255'],
            'due_before' => ['nullable', 'date'],
            'assignee' => ['nullable', 'string', 'max:255'],
            'author' => ['nullable', 'string', 'max:255'],
            'text' => ['nullable', 'string', 'max:255'],
            'limit' => ['nullable', 'integer', 'min:1'],
        ]);

        $repositories = filled($input['repository'] ?? null)
            ? $this->repositories->named($input['repository'])
            : Repository::query()->active()->get();

        if ($repositories->isEmpty()) {
            return filled($input['repository'] ?? null)
                ? "There is no repo or project called \"{$input['repository']}\". list_repositories shows what there is."
                : 'No repos are synced from GitHub yet.';
        }

        $limit = min($input['limit'] ?? config('donna.github.find_limit'), config('donna.github.find_limit_max'));
        $found = $this->finder->find($repositories, $input, $limit);

        if ($found->isEmpty()) {
            return 'Nothing matches that.';
        }

        return SyncedText::wrap('search of issues and pull requests', $found->map(fn (Issue|PullRequest $item): string => '- '.$this->text->line($item))->implode("\n"))
            .($found->count() === $limit ? "\nThat is the first {$limit}; narrow the search or raise the limit for more." : '');
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'repository' => $schema->string()->description('A repo\'s name, or a project\'s name for all of its repos. Leave out for every repo.'),
            'kind' => $schema->string()->enum(['issue', 'pull_request', 'any'])->description('Defaults to any.'),
            'state' => $schema->string()->enum(['open', 'closed', 'merged', 'all'])->description('Defaults to open.'),
            'label' => $schema->string()->description('An issue label, exactly as named.'),
            'milestone' => $schema->string()->description('Part of a milestone\'s name.'),
            'due_before' => $schema->string()->description('A date (YYYY-MM-DD): only what is in a milestone due on or before it.'),
            'assignee' => $schema->string()->description('A GitHub login.'),
            'author' => $schema->string()->description('A GitHub login.'),
            'text' => $schema->string()->description('Words to find in the title or description.'),
            'limit' => $schema->integer()->description('How many to return. Defaults to 30.'),
        ];
    }
}
