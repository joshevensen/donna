<?php

namespace App\Integrations\GitHub;

use App\Integrations\GitHub\Jobs\ApplyWebhook;
use App\Models\Integration;
use App\Models\WebhookDelivery;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

/**
 * Takes in one webhook from GitHub. A request that isn't signed with the
 * App's webhook secret is refused before anything is stored. A delivery
 * seen before is a no-op, so GitHub's "Redeliver" button is always safe.
 * An event from an installation Donna doesn't accept is dropped.
 */
class Webhook
{
    /**
     * Installation events that mean "this account now has the App".
     */
    private const array ARRIVING = ['created', 'unsuspend', 'new_permissions_accepted'];

    /**
     * @return WebhookDelivery|null The delivery to apply, or null when there is nothing to do.
     */
    public function receive(string $body, ?string $signature, ?string $deliveryId, ?string $event): ?WebhookDelivery
    {
        $integration = Integration::github();
        $secret = $integration?->credential('webhook_secret');

        // Compared in constant time, so the answer says nothing about how close a guess was.
        if (blank($secret) || blank($signature) || ! hash_equals('sha256='.hash_hmac('sha256', $body, $secret), $signature)) {
            throw new UnauthorizedHttpException('X-Hub-Signature-256', 'The signature is missing or wrong.');
        }

        $payload = json_decode($body, true);

        if (blank($deliveryId) || blank($event) || ! is_array($payload)) {
            throw new BadRequestHttpException('Not a GitHub webhook delivery.');
        }

        if (! $this->isFromAllowedInstallation($integration, $event, $payload)) {
            return null;
        }

        // The delivery ID is unique, so a second copy finds the first and stops here.
        $delivery = WebhookDelivery::query()->createOrFirst(
            ['integration_id' => $integration->id, 'external_id' => $deliveryId],
            ['event' => $event, 'payload' => $payload, 'created_at' => now()],
        );

        if (! $delivery->wasRecentlyCreated) {
            return null;
        }

        ApplyWebhook::dispatch($delivery->id);

        return $delivery;
    }

    /**
     * Whether the event is about an account Donna accepts. A new
     * installation is noted here either way, by account name and ID only.
     *
     * @param  array<string, mixed>  $payload
     */
    private function isFromAllowedInstallation(Integration $integration, string $event, array $payload): bool
    {
        $installationId = $payload['installation']['id'] ?? null;

        if ($installationId === null) {
            return false;
        }

        $installations = new Installations($integration);

        if ($event === 'installation' && in_array($payload['action'] ?? null, self::ARRIVING, true)) {
            return $installations->record((int) $installationId, $payload['installation']['account']['login'] ?? '', $payload['installation']['permissions'] ?? null);
        }

        return $installations->isAllowed((int) $installationId);
    }
}
