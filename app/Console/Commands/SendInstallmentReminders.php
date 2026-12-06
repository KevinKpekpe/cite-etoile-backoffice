<?php

namespace App\Console\Commands;

use App\Models\Installment;
use App\Models\User;
use App\Notifications\InstallmentReminderNotification;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

#[Signature('notifications:send-installment-reminders')]
#[Description('Envoie les rappels des échéances à venir et en retard')]
class SendInstallmentReminders extends Command
{
    public function handle(): int
    {
        $today = now('Africa/Kinshasa')->startOfDay();
        $sent = 0;

        Installment::query()->with(['subscription.customer.user', 'subscription.customer.assignedAgent'])
            ->whereColumn('amount_paid', '<', 'amount_due')
            ->whereDate('due_date', $today->copy()->addDays(3))
            ->chunkById(100, function ($installments) use ($today, &$sent): void {
                foreach ($installments as $installment) {
                    $sent += $this->notifyRecipients($installment, 'upcoming', "upcoming:{$installment->id}:3:{$today->toDateString()}");
                }
            });

        Installment::query()->with(['subscription.customer.user', 'subscription.customer.assignedAgent'])
            ->whereColumn('amount_paid', '<', 'amount_due')->whereDate('due_date', '<', $today)
            ->chunkById(100, function ($installments) use ($today, &$sent): void {
                foreach ($installments as $installment) {
                    $dueDate = Carbon::parse($installment->getRawOriginal('due_date'), 'Africa/Kinshasa')->startOfDay();
                    $daysOverdue = (int) $dueDate->diffInDays($today);

                    if ($daysOverdue % 2 === 1) {
                        $sent += $this->notifyRecipients($installment, 'overdue', "overdue:{$installment->id}:{$today->toDateString()}");
                    }
                }
            });

        $this->info("{$sent} notification(s) envoyée(s).");

        return self::SUCCESS;
    }

    private function notifyRecipients(Installment $installment, string $type, string $key): int
    {
        $sent = 0;
        foreach ($this->recipients($installment) as $recipient) {
            if ($recipient->hasRole('customer') && ! ($recipient->portal_notifications['payment_reminders'] ?? true)) {
                continue;
            }

            if ($recipient->notifications()->where('data->reminder_key', $key)->exists()) {
                continue;
            }
            $recipient->notify(new InstallmentReminderNotification($installment, $type, $key));
            $sent++;
        }

        return $sent;
    }

    /** @return Collection<int, User> */
    private function recipients(Installment $installment): Collection
    {
        $customer = $installment->subscription->customer;
        $direct = collect([$customer->user, $customer->assignedAgent])->filter();
        $supervisors = User::query()->where('status', 'active')
            ->whereHas('roles', fn ($query) => $query->whereIn('name', ['super_admin', 'admin', 'finance_manager', 'direction']))->get();

        return $direct->merge($supervisors)->unique('id')->values();
    }
}
