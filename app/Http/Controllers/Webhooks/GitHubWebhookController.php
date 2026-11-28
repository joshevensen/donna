<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Integrations\GitHub\Webhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Where GitHub tells Donna that something changed. GitHub calls it, not one
 * of Donna's clients, so it sits outside /api/v1 and outside sign-in: the
 * signature on each request is what turns strangers away.
 */
class GitHubWebhookController extends Controller
{
    /**
     * Check the signature, note the delivery and answer at once; a queued job applies it.
     */
    public function __invoke(Request $request, Webhook $webhook): JsonResponse
    {
        $webhook->receive(
            body: $request->getContent(),
            signature: $request->header('X-Hub-Signature-256'),
            deliveryId: $request->header('X-GitHub-Delivery'),
            event: $request->header('X-GitHub-Event'),
        );

        return response()->json(['status' => 'accepted'], 202);
    }
}
