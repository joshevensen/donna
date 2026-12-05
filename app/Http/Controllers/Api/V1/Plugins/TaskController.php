<?php

namespace App\Http\Controllers\Api\V1\Plugins;

use App\Code\Tasks\Queue;
use App\Enums\CodeTaskStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\PluginTaskResource;
use App\Models\CodeTask;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * What a run or a mockup skill reads: the next task to build, or one task.
 */
class TaskController extends Controller
{
    /**
     * The task a run that has started should claim, or 204 when there is
     * none: nothing is eligible, or as many are building as may.
     */
    public function next(Queue $queue): PluginTaskResource|Response
    {
        $task = $queue->next();

        return $task === null ? response()->noContent() : PluginTaskResource::load($task);
    }

    /**
     * One task. With a `run_id` it is also the build run's hold check,
     * made before every push: 409 once that run no longer holds the task
     * (Josh stopped it, or another run has it), and the run ends. A run
     * whose PR the webhook already moved to review still holds it: it may
     * be finishing (a repo with no CI counts as green once the PR is
     * ready). Without one it reads as is, for the mockup skills.
     */
    public function show(Request $request, CodeTask $codeTask): PluginTaskResource
    {
        $validated = $request->validate(['run_id' => ['sometimes', 'string', 'max:255']]);

        if (isset($validated['run_id'])) {
            $reachedReview = $codeTask->status === CodeTaskStatus::Review && $codeTask->run_id !== null && hash_equals($codeTask->run_id, $validated['run_id']);

            abort_unless($codeTask->isHeldBy($validated['run_id']) || $reachedReview, 409, "This run no longer holds {$codeTask->label()}. Stop here.");
        }

        return PluginTaskResource::load($codeTask);
    }
}
