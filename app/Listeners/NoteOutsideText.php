<?php

namespace App\Listeners;

use App\Actions\ReplyAttempt;
use App\Ai\Contracts\ReadsOutsideText;
use Laravel\Ai\Events\StepCompleted;
use Laravel\Ai\Events\ToolInvoked;
use Laravel\Ai\Responses\Data\ProviderToolCall;

/**
 * Notes on the reply being written that it has read text from outside:
 * through one of the GitHub tools, or through the provider's own web search
 * or web fetch. A plain check in code, so it can't be argued with.
 */
class NoteOutsideText
{
    public function __construct(private ReplyAttempt $attempt) {}

    public function handleToolInvoked(ToolInvoked $event): void
    {
        if ($event->tool instanceof ReadsOutsideText) {
            $this->attempt->noteOutsideText();
        }
    }

    /**
     * A step's own tools run after it completes, so a search or a fetch the
     * provider made in this step is noted before any of them does.
     */
    public function handleStepCompleted(StepCompleted $event): void
    {
        $readTheWeb = collect($event->response->providerToolCalls)->contains(fn (ProviderToolCall $call): bool => in_array($call->data['name'] ?? null, ['web_search', 'web_fetch'], true));

        if ($readTheWeb) {
            $this->attempt->noteOutsideText();
        }
    }
}
