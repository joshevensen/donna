<?php

namespace App\Code\Tasks;

use App\Costs\CostRecorder;
use App\Enums\CodeTaskNoteKind;
use App\Enums\CodeTaskStatus;
use App\Models\CodeTask;
use App\Models\CodeTaskNote;
use App\Models\Person;
use App\Notifications\CodeTaskQuestion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What a run reports, through the plugins' API, and what the webhook learns
 * about the same run. The ID in a fire is only a hint: a run claims a task,
 * a claim succeeds once, and only the run holding a task can report on it.
 */
class Runs
{
    public function __construct(
        private CodeTasks $tasks,
        private Queue $queue,
        private CostRecorder $costs,
        private Progress $progress,
    ) {}

    /**
     * Claim a task for a run. Returns the new run ID, or null when it can't
     * be claimed: someone else has it, or it is no longer eligible. The
     * session's URL is only shown to Josh, so a run that couldn't build one
     * still claims.
     */
    public function claim(CodeTask $task, string $sessionId, ?string $sessionUrl): ?string
    {
        return DB::transaction(function () use ($task, $sessionId, $sessionUrl): ?string {
            // Claims are serialized, so two runs racing can't both take the last slot or the same task.
            DB::select('select pg_advisory_xact_lock(?)', [crc32('donna:code-queue')]);

            $task = CodeTask::query()->with(['repository', 'pullRequest'])->lockForUpdate()->findOrFail($task->id);

            if (! $this->queue->canClaim($task)) {
                return null;
            }

            $runId = (string) Str::uuid();

            $this->tasks->move($task, CodeTaskStatus::Building, 'claimed by a run', [
                'run_id' => $runId,
                'session_id' => $sessionId,
                'session_url' => $sessionUrl,
                'claimed_at' => now(),
                'claimed_head_sha' => $task->pullRequest?->isOpen() ? $task->pullRequest->head_sha : null,
                'reported_ready_at' => null,
                'fired_at' => null,
                'fires' => 0,
                'blocked_reason' => null,
                'question' => null,
                'question_pushed_at' => null,
                'last_activity_at' => now(),
                'stall_reported_at' => null,
            ]);

            $this->costs->run($task);

            // Runs are starting again: a later failure is news again.
            CodeTaskNote::query()->whereNull('code_task_id')->where('kind', CodeTaskNoteKind::RunsNotStarting)->whereNull('told_at')->delete();
            app(Firing::class)->runsStarted();

            return $runId;
        });
    }

    /**
     * The run opened its PR. Idempotent: the webhook links it too, from the
     * PR's marker, and whichever comes second changes nothing.
     */
    public function pullRequest(CodeTask $task, int $number): void
    {
        $pullRequest = $task->repository->pullRequests()->where('number', $number)->first();

        $task->update([
            'pull_request_number' => $number,
            'pull_request_id' => $pullRequest?->id ?? ($task->pull_request_number === $number ? $task->pull_request_id : null),
            'last_activity_at' => now(),
        ]);
    }

    /**
     * The run is stuck and asked one question. Through the API or a PR
     * comment, whichever arrives first; Josh gets one push for it.
     */
    public function block(CodeTask $task, string $question): void
    {
        $pushed = DB::transaction(function () use ($task, $question): bool {
            $task = CodeTask::query()->with('repository')->lockForUpdate()->findOrFail($task->id);

            // Only a building task asks. Once it is blocked, the other path brings the same question: nothing to do.
            if ($task->status !== CodeTaskStatus::Building) {
                return false;
            }

            $this->tasks->move($task, CodeTaskStatus::Blocked, 'the run asked a question and stopped', [
                'blocked_reason' => CodeTask::QUESTION,
                'question' => Str::limit(trim($question), 5000),
                'question_pushed_at' => now(),
            ]);

            $this->ended($task);

            $this->tasks->note($task, CodeTaskNoteKind::Question, "{$task->label()} \"{$task->title}\" in {$task->repository->displayName()} is blocked: the run asked a question and stopped. "
                .'Josh had a push with it. Read it with code_task_read, help him answer (an answer can go into the spec), and it waits for his go.');

            return true;
        });

        if ($pushed) {
            rescue(fn () => Person::josh()?->user?->notify(new CodeTaskQuestion($task->refresh())));
        }
    }

    /**
     * The run reports it is done: the PR is ready and CI is green. Donna
     * still checks her own copy of the PR before moving it to review.
     */
    public function finished(CodeTask $task): void
    {
        $task->update(['reported_ready_at' => now(), 'last_activity_at' => now()]);

        $this->ended($task);
        $this->progress->check($task);
    }

    /**
     * A run did something: it is not stalled.
     */
    public function active(CodeTask $task): void
    {
        $task->update(['last_activity_at' => now()]);
    }

    /**
     * The run reported its end, so its cost row gets its duration.
     */
    private function ended(CodeTask $task): void
    {
        if ($task->claimed_at !== null) {
            $this->costs->runEnded($task, $task->claimed_at);
        }
    }
}
