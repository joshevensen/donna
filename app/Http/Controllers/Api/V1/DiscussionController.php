<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateDiscussionRequest;
use App\Http\Resources\MeResource;

class DiscussionController extends Controller
{
    /**
     * Turn discussion mode on or off. Only the state is saved: nothing is
     * sent to Donna and no reply is started, whichever way it is turned.
     */
    public function update(UpdateDiscussionRequest $request): MeResource
    {
        $user = $request->user();

        $user->forceFill(['discussion_mode' => $request->boolean('on')])->save();

        return new MeResource($user);
    }
}
