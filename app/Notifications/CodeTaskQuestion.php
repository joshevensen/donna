<?php

namespace App\Notifications;

use App\Models\CodeTask;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * A run got stuck and asked one question: the one push code work sends.
 * Sent once per question, whichever path (the PR comment or the run's own
 * call) brings it first. The question goes to Josh's lock screen only; it
 * reaches the model marked off as outside text.
 */
class CodeTaskQuestion extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60];

    public function __construct(public CodeTask $task) {}

    /**
     * @return list<class-string>
     */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        $tag = "code-task-question-{$this->task->id}";

        return (new WebPushMessage)
            ->title("{$this->task->label()} asks")
            ->body(Str::limit(Str::squish((string) $this->task->question), config('donna.push.body_characters'), '…'))
            ->icon('/icon-192.png')
            ->tag($tag)
            ->data(['url' => '/'])
            ->options(['TTL' => 86400, 'topic' => $tag]);
    }
}
