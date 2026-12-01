<?php

namespace App\Ai\Tools;

use App\Ai\Contracts\Classified;
use App\Ai\Contracts\ReadsOutsideText;
use App\Code\ProjectLines;
use App\Code\SyncedText;
use App\Code\WorkText;
use App\Memory\SubjectResolver;
use App\Models\Issue;
use App\Models\PullRequest;
use App\Models\Repository;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class ProjectStatus implements Classified, ReadsOutsideText, Tool
{
    public function __construct(
        private ProjectLines $lines,
        private WorkText $text,
        private SubjectResolver $subjects,
    ) {}

    public static function changes(): array
    {
        return [];
    }

    public function name(): string
    {
        return 'project_status';
    }

    public function description(): string
    {
        return 'Where Josh\'s code projects stand on GitHub, counted for you: for each project its repos, open issues and how many have a pull request linked, '
            .'its open pull requests with whether CI is passing, and its open milestones with due dates and how many issues are left. '
            .'With a project name, that project in full: every open issue and pull request. Use it for "what\'s the state of my projects?" and "what\'s left on Fibermade?". '
            .'Never count or work out CI yourself.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate(['project' => ['nullable', 'string', 'max:255']]);

        if (filled($input['project'] ?? null)) {
            $project = $this->subjects->project($input['project']);

            if ($project === null) {
                return "There is no project called \"{$input['project']}\".";
            }

            $line = $this->lines->for($project);
            $line->pullRequests->load(['issues', 'milestone']);

            return SyncedText::wrap("project status: {$project->name}", implode("\n", array_filter([
                $this->text->projectLine($line),
                $line->issues->isEmpty() ? null : "Open issues:\n".$line->issues->map(fn (Issue $issue): string => '- '.$this->text->line($issue))->implode("\n"),
                $line->pullRequests->isEmpty() ? null : "Open pull requests:\n".$line->pullRequests->map(fn (PullRequest $pullRequest): string => '- '.$this->text->line($pullRequest))->implode("\n"),
            ])));
        }

        $lines = $this->lines->all()->filter(fn ($line): bool => $line->repositories->isNotEmpty());
        $unlinked = $this->lines->unlinked();

        if ($lines->isEmpty() && $unlinked->isEmpty()) {
            return 'No repos are synced from GitHub yet.';
        }

        return SyncedText::wrap('project status', implode("\n", array_filter([
            $lines->map(fn ($line): string => $this->text->projectLine($line))->implode("\n"),
            $unlinked->isEmpty() ? null : 'Repos not in a project: '.$unlinked->map(fn (Repository $repository): string => $repository->displayName())->implode(', ').'.',
        ])));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('A project\'s name, for that project in full. Leave out for one line per project.'),
        ];
    }
}
