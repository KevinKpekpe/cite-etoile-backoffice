<?php

namespace App\Notifications;

use App\Models\Installment;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

class InstallmentReminderNotification extends Notification
{
    use Queueable;

    public function __construct(public Installment $installment, public string $reminderType, public string $reminderKey) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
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
