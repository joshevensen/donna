<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PullRequestResource;
use App\Models\PullRequest;

class PullRequestController extends Controller
{
    /**
     * One pull request as it is on the host, with its checks, for the viewer.
     */
    public function show(PullRequest $pullRequest): PullRequestResource
    {
        abort_unless($pullRequest->repository->isActive(), 404);

        return new PullRequestResource($pullRequest->load(['milestone', 'comments', 'checks', 'issues.repository']));
    }
}
