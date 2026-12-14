<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Installment;
use App\Models\Payment;
use App\Models\Plot;
use App\Models\SubscriptionRefund;
use Illuminate\Database\Eloquent\Collection;

class ReportService
{
    /** @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function generate(array $filters): array
    {
        $customers = Customer::query()
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->when($filters['customer_status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderBy('last_name')->get();
        $plots = Plot::query()->with('avenue.neighborhood')
            ->when($filters['plot_status'] ?? null, fn ($query, $status) => $query->where('commercial_status', $status))
            ->orderBy('reference')->get();
        $payments = Payment::query()->with(['customer', 'subscription.paymentPlan', 'receivedBy'])
            ->where('status', 'validated')
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('payment_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('payment_date', '<=', $to))
            ->when($filters['payment_plan_id'] ?? null, fn ($query, $plan) => $query->whereHas('subscription', fn ($query) => $query->where('payment_plan_id', $plan)))
            ->when($filters['agent_id'] ?? null, fn ($query, $agent) => $query->where('received_by', $agent))
            ->latest('payment_date')->get();
        $refunds = SubscriptionRefund::query()->with(['subscription.customer', 'subscription.paymentPlan', 'recordedBy'])
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('refunded_on', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('refunded_on', '<=', $to))
            ->when($filters['payment_plan_id'] ?? null, fn ($query, $plan) => $query->whereHas('subscription', fn ($query) => $query->where('payment_plan_id', $plan)))
            ->when($filters['agent_id'] ?? null, fn ($query, $agent) => $query->where('recorded_by', $agent))
            ->latest('refunded_on')->latest('id')->get();
        $collected = $payments->groupBy('currency')->map(fn ($rows): int => $rows->sum(fn (Payment $payment): int => (int) round((float) $payment->amount * 100)));
        $refunded = $refunds->groupBy('currency')->map(fn ($rows): int => $rows->sum(fn (SubscriptionRefund $refund): int => (int) round((float) $refund->amount * 100)));
        $financial = $collected->keys()->merge($refunded->keys())->unique()->sort()->values()->map(function (string $currency) use ($collected, $refunded): array {
            $in = $collected->get($currency, 0);
            $out = $refunded->get($currency, 0);

            return ['currency' => $currency, 'collected' => $in, 'refunded' => $out, 'net' => $in - $out];
        });
        $overdue = Installment::query()->with(['subscription.customer', 'subscription.plot'])
            ->whereDate('due_date', '<', now()->toDateString())->whereColumn('amount_paid', '<', 'amount_due')
            ->oldest('due_date')->get();

        return [
            'customers' => $customers, 'plots' => $plots, 'payments' => $payments, 'refunds' => $refunds, 'financial' => $financial, 'overdue' => $overdue,
            'customerCounts' => $customers->countBy('status'), 'plotCounts' => $plots->countBy('commercial_status'),
            'paymentTotal' => (float) $payments->sum('amount'), 'overdueTotal' => (float) $overdue->sum('balance'),
        ];
    }

    /** @param array<string, mixed> $report
     * @return Collection<int, Customer|Plot|Payment|Installment|SubscriptionRefund>
     */
    public function rows(array $report, string $type): Collection
    {
        /** @var Collection<int, Customer|Plot|Payment|Installment|SubscriptionRefund> */
        return $report[$type];
    }
}
