<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Installment;
use App\Models\Payment;
use App\Models\Subscription;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $customer = $this->customer($request);
        $subscriptions = $customer->subscriptions()->with([
            'plot' => fn ($plot) => $plot->withTrashed(),
            'plot.avenue.neighborhood',
            'paymentPlan' => fn ($plan) => $plan->withTrashed(),
        ])
            ->withSum(['payments as validated_paid' => fn ($query) => $query->where('status', 'validated')->whereNull('ancillary_fee_id')], 'amount')
            ->latest()->get();
        $nextInstallment = Installment::query()->whereHas('subscription', fn ($query) => $query->whereBelongsTo($customer)
            ->whereNotIn('commercial_status', Subscription::CLOSED_STATUSES))
            ->whereIn('status', ['upcoming', 'due', 'partially_paid', 'overdue'])->orderBy('due_date')->first();

        return view('portal.dashboard', [
            'customer' => $customer,
            'subscriptions' => $subscriptions,
            'paid' => (float) Payment::query()->whereBelongsTo($customer)->whereNull('ancillary_fee_id')->where('status', 'validated')->sum('amount'),
            'remaining' => (float) $subscriptions->reject->isClosed()->sum('balance'),
            'nextInstallment' => $nextInstallment,
        ]);
    }

    private function customer(Request $request): Customer
    {
        return $request->user()->customer()->firstOrFail();
    }
}
