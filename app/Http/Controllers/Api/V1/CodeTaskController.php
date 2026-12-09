<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CodeTaskResource;
use App\Models\CodeTask;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Code Tasks for the web app, read-only, for the chat to link to. Not a
 * board: the queue is Donna's, and Josh changes it by telling her.
 */
class CodeTaskController extends Controller
{
    private const array WITH = ['project', 'repository', 'pullRequest.repository', 'pullRequest.checks', 'dependencies'];

    /**
     * Unfinished tasks in queue order, then finished ones, latest first.
     */
    public function index(): AnonymousResourceCollection
    {
        $tasks = CodeTask::query()->with(self::WITH)->get()->sortBy(fn (CodeTask $task): array => $task->status->isFinished()
            ? [1, -($task->status_changed_at ?? $task->updated_at)->getTimestamp(), 0]
            : [0, $task->position, $task->id]);

        return CodeTaskResource::collection($tasks->values());
    }

    /**
     * One task, with its spec's markdown and its attachments for the read-only task view.
     */
    public function show(CodeTask $codeTask): CodeTaskResource
    {
        return new CodeTaskResource($codeTask->load([...self::WITH, 'specFile.currentVersion', 'files.file']));
    }
}
