<?php

namespace App\Http\Controllers\Api\V1;

use App\Code\Lookup;
use App\Http\Controllers\Controller;
use App\Http\Requests\LookupRequest;
use Illuminate\Http\JsonResponse;

class LookupController extends Controller
{
    /**
     * What `/issue {repo} {number}` or `/doc {repo} {name}` matches: one
     * row to open, several to choose from, or none with a sentence saying
     * so. The matching rules live in PHP, once.
     */
    public function __invoke(LookupRequest $request, Lookup $lookup): JsonResponse
    {
        $found = $request->validated('command') === 'issue'
            ? $lookup->issue($request->validated('repo'), (int) $request->validated('number'))
            : $lookup->doc($request->validated('repo'), $request->validated('q'));

        return response()->json(['data' => $found]);
    }
}
