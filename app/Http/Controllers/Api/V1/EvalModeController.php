<?php

namespace App\Http\Controllers\Api\V1;

use App\Evals\Review;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateEvalModeRequest;
use App\Http\Resources\MeResource;
use App\Http\Resources\MessageResource;
use Illuminate\Http\Resources\Json\JsonResource;

class EvalModeController extends Controller
{
    /**
     * Turn eval mode on or off: the `/eval` command. Turning it on posts
     * Donna's line saying what is waiting, written by code, and returns it
     * so the app shows it at once; no reply is started either way.
     */
    public function update(UpdateEvalModeRequest $request, Review $review): JsonResource
    {
        $user = $request->user();

        $message = $review->switch($user, $request->boolean('on'));

        return (new MeResource($user))->additional([
            'message' => $message === null ? null : new MessageResource($message),
        ]);
    }
}
