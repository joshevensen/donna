<?php

namespace App\Jobs;

use App\Code\Tasks\CodeTasks;
use App\Enums\CodeTaskNoteKind;
use App\Enums\CodeTaskStatus;
use App\Models\CodeTask;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * A run building with no push or PR activity for `donna.code.stall_hours`
 * since its claim or its last activity is reported to Josh, with its
 * session link, once per quiet spell. Donna never retries it on her own:
 * he says stop, then go.
 */
class ReportStalledRuns implements ShouldQueue
{
    use Queueable;

    public function handle(CodeTasks $tasks): void
    {
        $since = now()->subMinutes((int) round(config('donna.code.stall_hours') * 60));

        CodeTask::query()
            ->where('status', CodeTaskStatus::Building)
            ->whereRaw('coalesce(last_activity_at, claimed_at) <= ?', [$since])
            ->where(fn ($query) => $query->whereNull('stall_reported_at')->orWhereColumn('stall_reported_at', '<', 'last_activity_at'))
            ->with('repository')
            ->each(function (CodeTask $task) use ($tasks): void {
                $quiet = ($task->last_activity_at ?? $task->claimed_at)->diffForHumans(syntax: true, parts: 2);

                $task->update(['stall_reported_at' => now()]);

                $tasks->note($task, CodeTaskNoteKind::Stalled, "The run building {$task->label()} \"{$task->title}\" in {$task->repository->displayName()} has stalled: no push or PR activity for {$quiet}. "
                    .($task->session_url ? "Its session: {$task->session_url}. " : "Its session ID: {$task->session_id}. ")
                    ."Donna doesn't retry it on her own: Josh says stop, then go when he wants it run again.");
            });
    }
}
