<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\IssueResource;
use App\Models\Issue;

class IssueController extends Controller
{
    /**
     * One issue as it is on the host, for the viewer. One deleted there is gone here too.
     */
    public function show(Issue $issue): IssueResource
    {
        abort_if($issue->removed_at !== null || ! $issue->repository->isActive(), 404);

        return new IssueResource($issue->load(['milestone', 'comments', 'pullRequests.checks', 'pullRequests.repository']));
    }
}
