<?php

namespace App\Notifications;

use App\Models\Customer;
use Illuminate\Notifications\Notification;

class CustomerProblemReportedNotification extends Notification
{
    public function __construct(
        private readonly Customer $customer,
        private readonly string $subject,
        private readonly string $description,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{title_key: string, message_key: string, message_parameters: array{customer: string, subject: string}, details: string, action_url: string} */
    public function toDatabase(object $notifiable): array
    {
        return [
            'title_key' => 'portal.problem_report.notification_title',
            'message_key' => 'portal.problem_report.notification_message',
            'message_parameters' => [
                'customer' => $this->customer->customer_number,
                'subject' => $this->subject,
            ],
            'details' => $this->description,
            'action_url' => route('customers.show', $this->customer, false),
        ];
    }
}
