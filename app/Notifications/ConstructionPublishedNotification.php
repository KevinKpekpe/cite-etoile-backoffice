<?php

namespace App\Notifications;

use App\Models\ConstructionUpdate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class ConstructionPublishedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public ConstructionUpdate $update) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        $channels = ['database'];
        if (config('webpush.vapid.public_key') && config('webpush.vapid.private_key') && $notifiable->pushSubscriptions()->exists()) {
            $channels[] = WebPushChannel::class;
        }

        return $channels;
    }

    /** @return array<string, string> */
    public function viaConnections(): array
    {
        return ['database' => 'sync', WebPushChannel::class => 'database'];
    }

    /** @return array<string, string> */
    public function viaQueues(): array
    {
        return [WebPushChannel::class => 'push'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $notifiable->status === 'active'
            && ($notifiable->portal_notifications['construction_updates'] ?? true)
            && $notifiable->customer?->id === $this->update->subscription->customer_id;
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'construction', 'title_key' => 'construction.notification_title',
            'message_key' => 'construction.notification_message',
            'message_parameters' => ['progress' => $this->update->progress],
            'action_url' => route('portal.construction.index', $this->update->subscription_id),
            'construction_update_id' => $this->update->id,
        ];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)->title(config('app.name'))
            ->body(__('construction.notification_title', [], $notifiable->locale ?? config('app.locale')))
            ->icon('/images/cite-etoile-logo-v1.png')->tag('construction-'.$this->update->id)
            ->data(['url' => route('portal.construction.index', $this->update->subscription_id, false)])
            ->options(['TTL' => 86400]);
    }
}
