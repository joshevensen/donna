<?php

namespace App\Http\Controllers\Api\V1\Plugins;

use App\Code\Tasks\Runs;
use App\Enums\CodeTaskStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\PluginTaskResource;
use App\Integrations\GitHub\RunMarker;
use App\Models\CodeTask;
use Illuminate\Http\Request;

/**
 * What a build run reports: its claim, its PR, its question, its end.
 * Every call after the claim carries the run ID the claim returned, and is
 * refused with 409 once that run no longer holds the task (Josh stopped
 * it, or another run has it): the run then ends.
 */
class RunController extends Controller
{
    public function __construct(private Runs $runs) {}

    /**
     * Claim the task. Returns the run ID every later call carries; 409 when
     * it is taken or no longer eligible. The session's URL is optional: it
     * is only shown to Josh, and a claim never fails for want of a link.
     */
    public function claim(Request $request, CodeTask $codeTask): PluginTaskResource
    {
        $validated = $request->validate([
            'session_id' => ['required', 'string', 'max:255'],
            'session_url' => ['nullable', 'url:https', 'max:500'],
        ]);

        $runId = $this->runs->claim($codeTask, $validated['session_id'], $validated['session_url'] ?? null);

        abort_if($runId === null, 409, "{$codeTask->label()} can't be claimed: another run has it, or it is no longer next. Ask for the next task again.");

        return PluginTaskResource::load($codeTask->refresh())->additional(['run_id' => $runId]);
    }

    /**
     * The run opened its PR. Idempotent.
     */
    public function pullRequest(Request $request, CodeTask $codeTask): PluginTaskResource
    {
        $validated = $request->validate([
            'run_id' => ['required', 'string'],
            'number' => ['required', 'integer', 'min:1'],
            'url' => ['nullable', 'url', 'max:500'],
        ]);

        $this->ensureHeld($codeTask, $validated['run_id']);
        $this->runs->pullRequest($codeTask, (int) $validated['number']);

        return PluginTaskResource::load($codeTask->refresh());
    }

    /**
     * The run is stuck on one question and ends. Idempotent: the same
     * question also arrives as a PR comment, and Josh gets one push.
     */
    public function blocked(Request $request, CodeTask $codeTask): PluginTaskResource
    {
        $validated = $request->validate([
            'run_id' => ['required', 'string'],
            'question' => ['required', 'string', 'max:5000'],
        ]);

        $alreadyAsked = $codeTask->status === CodeTaskStatus::Blocked && $codeTask->blocked_reason === CodeTask::QUESTION;

        $this->ensureHeld($codeTask, $validated['run_id'], $alreadyAsked);

        // The run sends the same file it posts on the PR, marker and all; Josh's push gets the question alone.
        $this->runs->block($codeTask, RunMarker::withoutMarker($validated['question']));

        return PluginTaskResource::load($codeTask->refresh());
    }

    /**
     * The run finished: the PR is ready and CI is green. Idempotent: the
     * webhook may have moved the task to review already.
     */
    public function ready(Request $request, CodeTask $codeTask): PluginTaskResource
    {
        $validated = $request->validate(['run_id' => ['required', 'string']]);

        $this->ensureHeld($codeTask, $validated['run_id'], $codeTask->status === CodeTaskStatus::Review);
        $this->runs->finished($codeTask);

        return PluginTaskResource::load($codeTask->refresh());
    }

    /**
     * Refuse a run that no longer holds the task. A report the webhook
     * already brought (the same question, the same review) is still this
     * run's, and is let through.
     */
    private function ensureHeld(CodeTask $task, string $runId, bool $alreadyReported = false): void
    {
        $isThisRun = $task->run_id !== null && hash_equals($task->run_id, $runId);

        abort_unless($task->isHeldBy($runId) || ($isThisRun && $alreadyReported), 409, "This run no longer holds {$task->label()}. Stop here.");
    }
}
