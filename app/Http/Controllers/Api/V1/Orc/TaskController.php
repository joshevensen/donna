<?php

namespace App\Http\Controllers\Api\V1\Orc;

use App\Code\Tasks\Queue;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrcTaskResource;
use App\Models\CodeTask;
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
    public function next(Queue $queue): OrcTaskResource|Response
    {
        $task = $queue->next();

        return $task === null ? response()->noContent() : OrcTaskResource::load($task);
    }

    public function show(CodeTask $codeTask): OrcTaskResource
    {
        return OrcTaskResource::load($codeTask);
    }
}
