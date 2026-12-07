<?php

namespace App\Notifications;

use App\Models\Message;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * The weekly run scored a kind of her work lower than the week before, by
 * more than the threshold. The only eval result that pushes.
 */
class EvalsDropped extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60];

    /**
     * @param  list<string>  $kinds  What dropped, as the report names it.
     */
    public function __construct(public Message $report, public array $kinds) {}

    /**
     * @return list<class-string>
     */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        $tag = "evals-{$this->report->id}";

        return (new WebPushMessage)
            ->title('Donna')
            ->body('Eval scores dropped this week: '.implode(', ', $this->kinds).'.')
            ->icon('/icon-192.png')
            ->tag($tag)
            ->data(['url' => '/'])
            ->options(['TTL' => 86400, 'topic' => $tag]);
    }
}
