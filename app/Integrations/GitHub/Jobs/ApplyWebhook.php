<?php

namespace App\Integrations\GitHub\Jobs;

use App\Integrations\GitHub\WebhookHandler;
use App\Jobs\EmbedSourceChunks;
use App\Models\SourceChunk;
use App\Models\WebhookDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Applies one stored webhook delivery to Donna's tables, once.
 */
class ApplyWebhook implements ShouldQueue
{
    use Queueable, SyncsGitHub {
        failed as markIntegrationFailing;
    }

    public function __construct(public int $deliveryId) {}

    public function handle(WebhookHandler $handler): void
    {
        $delivery = WebhookDelivery::query()->find($this->deliveryId);

        if ($delivery === null || $delivery->processed_at !== null) {
            return;
        }

        $this->mindingTheLimit(function () use ($handler, $delivery): void {
            $handler->apply($delivery);

            $delivery->update(['processed_at' => now(), 'error' => null]);

            if (SourceChunk::query()->whereNull('embedding')->exists()) {
                EmbedSourceChunks::dispatch();
            }
        });
    }

    /**
     * Out of retries: the reason stays on the delivery, where it can be looked at.
     */
    public function failed(?Throwable $exception): void
    {
        WebhookDelivery::query()->whereKey($this->deliveryId)->update([
            'error' => Str::limit($exception?->getMessage() ?? 'unknown', 1000),
        ]);

        $this->markIntegrationFailing($exception);
    }

    protected function failureLabel(): string
    {
        $event = WebhookDelivery::query()->find($this->deliveryId)?->event ?? 'an';

        return "Applying a GitHub {$event} event failed";
    }
}
