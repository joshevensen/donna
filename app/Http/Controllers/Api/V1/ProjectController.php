<?php

namespace App\Http\Controllers\Api\V1;

use App\Code\ProjectLines;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProjectResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProjectController extends Controller
{
    /**
     * Every project that hasn't been dropped, by name, each with its line,
     * for `/projects`. Answered by queries: no model is asked.
     */
    public function index(ProjectLines $lines): AnonymousResourceCollection
    {
        return ProjectResource::collection($lines->all())->additional([
            'meta' => ['unlinked_repositories' => $lines->unlinked()->count()],
        ]);
    }
}
