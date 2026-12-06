<?php

namespace App\Notifications;

use App\Models\Installment;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class InstallmentReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Installment $installment, public string $reminderType, public string $reminderKey) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if (config('webpush.vapid.public_key') && config('webpush.vapid.private_key')
            && $notifiable->pushSubscriptions()->exists()) {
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
        if ($channel !== WebPushChannel::class) {
            return true;
        }

        return $notifiable->status === 'active'
            && (! $notifiable->hasRole('customer') || ($notifiable->portal_notifications['payment_reminders'] ?? true))
            && $this->installment->fresh()?->balance > 0;
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        $locale = $notifiable->locale ?? config('app.locale');

        return (new WebPushMessage)
            ->title(config('app.name'))
            ->body(__('push.reminder', [], $locale))
            ->icon('/images/cite-etoile-logo-v1.png')
            ->tag($this->reminderKey)
            ->data(['url' => '/notifications'])
            ->options(['TTL' => 86400]);
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        /** @var User $notifiable */
        $subscription = $this->installment->subscription;
        $isOverdue = $this->reminderType === 'overdue';
        $balance = number_format((float) $this->installment->balance, 2, ',', ' ');
        $dueDate = Carbon::parse($this->installment->getRawOriginal('due_date'));

        return [
            'reminder_key' => $this->reminderKey,
            'type' => $this->reminderType,
            'title' => $isOverdue ? 'Échéance en retard' : 'Échéance à venir',
            'title_key' => $isOverdue ? 'notifications.reminder.overdue_title' : 'notifications.reminder.upcoming_title',
            'message' => $isOverdue
                ? "L’échéance de {$balance} USD du {$dueDate->format('d/m/Y')} est toujours impayée."
                : "Une échéance de {$balance} USD arrive le {$dueDate->format('d/m/Y')}.",
            'message_key' => $isOverdue ? 'notifications.reminder.overdue_message' : 'notifications.reminder.upcoming_message',
            'message_parameters' => ['amount' => $balance, 'date' => $dueDate->format('d/m/Y')],
            'installment_id' => $this->installment->id,
            'subscription_id' => $subscription->id,
            'due_date' => $dueDate->toDateString(),
            'action_url' => $notifiable->hasRole('customer')
                ? route('portal.subscriptions.show', $subscription)
                : route('subscriptions.installments.index', $subscription),
        ];
    }

    public function databaseType(object $notifiable): string
    {
        return 'installment-reminder';
    }
}
