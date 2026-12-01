<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Actions;
use App\Http\Controllers\Controller;
use App\Http\Resources\ActionResource;
use App\Models\Action;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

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
    public function approve(Request $request, Action $action, Actions $actions): ActionResource
    {
        $this->tappedInTheApp($request);

        return new ActionResource($actions->approve($action));
    }

    public function decline(Request $request, Action $action, Actions $actions): ActionResource
    {
        $this->tappedInTheApp($request);

        return new ActionResource($actions->decline($action));
    }

    /**
     * Decline everything that is waiting: the `/decline` command.
     */
    public function declineAll(Request $request, Actions $actions): JsonResponse
    {
        $this->tappedInTheApp($request);

        return response()->json(['declined' => $actions->declineAll()]);
    }

    /**
     * An approval is Josh's tap in the app he is signed in to. An API token
     * is for a program, and a program doesn't approve: not a script, and
     * not a worker Donna runs.
     */
    private function tappedInTheApp(Request $request): void
    {
        abort_if($request->user()?->currentAccessToken() instanceof PersonalAccessToken, 403, 'Approvals are tapped in the app, not sent with a token.');
    }
}
