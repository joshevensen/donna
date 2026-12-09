<?php

namespace App\Notifications;

use App\Enums\AiModelStatus;
use App\Models\AiModel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * A model Donna uses is being retired, or was. Pushed once, with the date
 * when Anthropic gave one; she tells him the rest in her next reply.
 */
class ModelLeaving extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60];

    /**
     * @param  list<string>  $uses  The capabilities it is used for.
     */
    public function __construct(public AiModel $model, public array $uses) {}

    /**
     * @return list<class-string>
     */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        $tag = "model-{$this->model->id}-{$this->model->status->value}";
        $date = $this->model->retires_at?->timezone(config('donna.timezone'))->format('M j, Y');

        $body = $this->model->status === AiModelStatus::Retired
            ? "{$this->model->name()} was retired. Donna uses it for ".implode(' and ', $this->uses).'.'
            : "{$this->model->name()} is deprecated".($date === null ? '' : ", retiring {$date}").'. Donna uses it for '.implode(' and ', $this->uses).'.';

        return (new WebPushMessage)
            ->title('Donna')
            ->body($body)
            ->icon('/icon-192.png')
            ->tag($tag)
            ->data(['url' => '/'])
            ->options(['TTL' => 86400, 'topic' => $tag]);
    }
}
