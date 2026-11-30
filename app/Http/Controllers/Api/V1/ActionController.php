<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Actions;
use App\Http\Controllers\Controller;
use App\Http\Resources\ActionResource;
use App\Models\Action;
use Illuminate\Http\JsonResponse;

/**
 * Josh's taps on an approval card. These endpoints are the only way an
 * action that waits ever runs, and only a signed-in client can call them:
 * Donna has no tool that approves.
 */
class ActionController extends Controller
{
    /**
     * Run a pending action's stored payload, once. A second tap, or a tap
     * on one that was declined or replaced, changes nothing and returns it
     * as it stands. A failure is a state of the action, not an error here.
     */
    public function approve(Action $action, Actions $actions): ActionResource
    {
        return new ActionResource($actions->approve($action));
    }

    public function decline(Action $action, Actions $actions): ActionResource
    {
        return new ActionResource($actions->decline($action));
    }

    /**
     * Decline everything that is waiting: the `/decline` command.
     */
    public function declineAll(Actions $actions): JsonResponse
    {
        return response()->json(['declined' => $actions->declineAll()]);
    }
}
