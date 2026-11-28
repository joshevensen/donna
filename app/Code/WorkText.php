<?php

namespace App\Code;

use App\Models\Issue;
use App\Models\Milestone;
use App\Models\PullRequest;
use App\Models\Repository;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Writes issues, pull requests and project lines as the plain text Donna's
 * tools return. Formatting is code; nothing here is a model's wording.
 */
class WorkText
{
    /**
     * One issue or pull request on one line: where, what, its state, and what it is tied to.
     */
    public function line(Issue|PullRequest $item): string
    {
        $isIssue = $item instanceof Issue;

        return implode(' — ', array_filter([
            $item->repository->displayName()." #{$item->number} (".($isIssue ? 'issue' : 'pull request').", {$this->state($item)}) {$item->title}",
            $isIssue && $item->labels !== [] ? 'labels: '.implode(', ', $item->labels) : null,
            $item->milestone !== null ? 'milestone: '.$this->milestone($item->milestone) : null,
            $item->assignees !== [] ? 'assigned: '.implode(', ', $item->assignees) : null,
            $isIssue ? $this->linkedPullRequests($item) : $item->ci()->label(),
            ! $isIssue && $item->issues->isNotEmpty() ? 'closes '.$item->issues->map(fn (Issue $issue): string => "#{$issue->number}")->implode(', ') : null,
            $item->url,
        ]));
    }

    /**
     * A project's line: its repos, open issues and how many have a pull
     * request, each open pull request with its CI, and its open milestones.
     */
    public function projectLine(ProjectLine $line): string
    {
        $project = $line->project;

        $heading = "{$project->name} (".implode(', ', array_filter([$project->tier?->value, $project->status->value])).')';

        if ($line->repositories->isEmpty()) {
            return "{$heading} — no repos linked.";
        }

        $issues = $line->openIssues();
        $withPullRequest = $line->openIssuesWithPullRequest();

        return implode("\n", array_filter([
            $heading.' — repos: '.$line->repositories->map(fn (Repository $repository): string => $repository->displayName())->implode(', '),
            '  '.$issues.' open '.Str::plural('issue', $issues).($issues > 0 ? ", {$withPullRequest} with a pull request linked" : '').'.',
            '  '.($line->pullRequests->isEmpty() ? 'No open pull requests.' : 'Open pull requests: '.$line->pullRequests
                ->map(fn (PullRequest $pullRequest): string => "#{$pullRequest->number} {$pullRequest->title} ({$pullRequest->repository->displayName()}".($pullRequest->draft ? ', draft' : '').') '.$pullRequest->ci()->label())
                ->implode('; ').'.'),
            $line->milestones->isEmpty() ? null : '  Open milestones: '.$line->milestones
                ->map(fn (Milestone $milestone): string => $this->milestone($milestone).', '.$line->openIn($milestone).' open')
                ->implode('; ').'.',
        ]));
    }

    /**
     * A milestone with its due date, when it has one.
     */
    public function milestone(Milestone $milestone): string
    {
        return $milestone->title.($milestone->dueDate() !== null ? " (due {$milestone->dueDate()})" : '');
    }

    /**
     * "open", "closed", "merged", or "open, draft".
     */
    public function state(Issue|PullRequest $item): string
    {
        return $item->state->value.($item instanceof PullRequest && $item->draft && $item->isOpen() ? ', draft' : '');
    }

    /**
     * A date in Josh's timezone.
     */
    public function date(?CarbonInterface $moment): string
    {
        return $moment === null ? 'unknown' : $moment->copy()->timezone(config('donna.timezone'))->format('Y-m-d');
    }

    /**
     * Which pull requests close an issue, each with its CI, or that none does.
     */
    private function linkedPullRequests(Issue $issue): string
    {
        return $issue->pullRequests->isEmpty() ? 'no pull request' : $issue->pullRequests
            ->map(fn (PullRequest $pullRequest): string => "PR #{$pullRequest->number} ({$this->state($pullRequest)}, {$pullRequest->ci()->label()})")
            ->implode(', ');
    }
}
