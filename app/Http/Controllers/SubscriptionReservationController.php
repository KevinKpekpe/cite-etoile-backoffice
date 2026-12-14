<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSubscriptionReservationRequest;
use App\Models\Customer;
use App\Models\PaymentPlan;
use App\Models\Plot;
use App\Models\Subscription;
use App\Services\AuditService;
use App\Services\InstallmentScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubscriptionReservationController extends Controller
{
    public function edit(Request $request, Subscription $subscription): View|RedirectResponse
    {
        if (! $subscription->canEditReservation()) {
            return redirect()->route('subscriptions.show', $subscription)
                ->with('error', __('Seule une réservation en attente, sans engagement ni paiement, peut être modifiée.'));
        }

        return view('subscriptions.edit-reservation', [
            'subscription' => $subscription->load(['customer', 'plot', 'paymentPlan']),
            'plots' => Plot::query()->assignable()->whereKeyNot($subscription->plot_id)->orderBy('reference')->get(),
            'plans' => PaymentPlan::query()->where('active', true)->whereKeyNot($subscription->payment_plan_id)
                ->where(fn ($query) => $query->whereNull('valid_from')->orWhereDate('valid_from', '<=', $subscription->subscription_date))
                ->where(fn ($query) => $query->whereNull('valid_until')->orWhereDate('valid_until', '>=', $subscription->subscription_date))
                ->orderBy('name')->get(),
            'canAdjustPrice' => $request->user()->can('payments.cancel'),
        ]);
    }

    public function update(UpdateSubscriptionReservationRequest $request, Subscription $subscription, InstallmentScheduleService $schedule, AuditService $audit): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($request, $subscription, $validated, $schedule, $audit): void {
            $customer = Customer::query()->lockForUpdate()->find($subscription->customer_id);
            $subscription = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
            if ($customer === null || $customer->status === 'archived' || ! $subscription->canEditReservation()) {
                throw ValidationException::withMessages(['reason' => __('Seule une réservation en attente, sans engagement ni paiement, peut être modifiée.')]);
            }

            $plotId = $request->integer('plot_id');
            $plots = Plot::withTrashed()->whereKey([$subscription->plot_id, $plotId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $oldPlot = $plots->get($subscription->plot_id);
            $plot = $plots->get($plotId);
            $moving = $subscription->plot_id !== $plotId;
            if ($plot === null || $plot->trashed()
                || ($moving && ($plot->commercial_status !== 'available' || $plot->blockingSubscriptions()->exists()))) {
                throw ValidationException::withMessages(['plot_id' => __('Cette parcelle n’est plus disponible.')]);
            }

            $planId = $request->integer('payment_plan_id');
            $changingPlan = $subscription->payment_plan_id !== $planId;
            $terms = $changingPlan ? $this->planTerms($planId, $subscription) : $subscription->only(['contract_total', 'monthly_amount', 'duration_months', 'includes_construction']);
            if (isset($validated['new_price'])) {
                $totalCents = (int) round((float) $validated['new_price'] * 100);
                $terms['contract_total'] = number_format($totalCents / 100, 2, '.', '');
                $terms['monthly_amount'] = $terms['duration_months'] > 0
                    ? number_format(intdiv($totalCents, $terms['duration_months']) / 100, 2, '.', '')
                    : null;
            }

            $duration = (int) $terms['duration_months'];
            $totalCents = (int) round((float) $terms['contract_total'] * 100);
            $monthlyCents = (int) round((float) $terms['monthly_amount'] * 100);
            if ($duration > 0 && ($monthlyCents <= 0 || $totalCents <= $monthlyCents * ($duration - 1))) {
                throw ValidationException::withMessages(['new_price' => __('Le prix et la durée ne permettent pas un échéancier valide.')]);
            }

            $start = CarbonImmutable::parse($validated['start_date']);
            $changes = [
                ...$terms, 'plot_id' => $plotId, 'payment_plan_id' => $planId,
                'start_date' => $start->toDateString(), 'expected_end_date' => $start->addMonths($duration)->toDateString(),
                'development_payment_mode' => $validated['development_payment_mode'],
            ];
            $old = $subscription->only(array_keys($changes));

            try {
                $subscription->update($changes);
            } catch (UniqueConstraintViolationException $exception) {
                if (! str_contains((string) ($exception->errorInfo[2] ?? ''), 'uq_active_subscription_per_plot')) {
                    throw $exception;
                }

                throw ValidationException::withMessages(['plot_id' => __('Cette parcelle est déjà attribuée.')]);
            }

            if ($moving) {
                $plot->update(['commercial_status' => 'reserved']);
                if ($oldPlot !== null && ! $oldPlot->trashed() && $oldPlot->commercial_status === 'reserved'
                    && ! $oldPlot->blockingSubscriptions()->exists()) {
                    $oldPlot->update(['commercial_status' => $oldPlot->hasOutstandingRefunds() ? 'subscribed' : 'available']);
                }
            }

            if ($subscription->wasChanged(['contract_total', 'monthly_amount', 'duration_months', 'start_date'])) {
                $subscription->installments()->delete();
                $schedule->generate($subscription);
                $schedule->refreshStatuses($subscription);
            }

            $audit->record($request->user(), 'subscription.reservation_updated', $subscription, $old, [
                ...$subscription->only(array_keys($changes)), 'reason' => $validated['reason'],
            ], $request);
        }, 3);

        return redirect()->route('subscriptions.show', $subscription)->with('status', __('Réservation modifiée.'));
    }

    /** @return array{contract_total: string, monthly_amount: string|null, duration_months: int, includes_construction: bool} */
    private function planTerms(int $planId, Subscription $subscription): array
    {
        $plan = PaymentPlan::query()->lockForUpdate()->find($planId);
        $date = CarbonImmutable::parse($subscription->subscription_date);
        if ($plan === null || ! $plan->active
            || ($plan->valid_from !== null && CarbonImmutable::parse($plan->valid_from)->gt($date))
            || ($plan->valid_until !== null && CarbonImmutable::parse($plan->valid_until)->lt($date))) {
            throw ValidationException::withMessages(['payment_plan_id' => __('Cette formule n’est pas valide à la date de souscription.')]);
        }

        return [
            'contract_total' => number_format((float) $plan->total_price, 2, '.', ''),
            'monthly_amount' => $plan->monthly_amount === null ? null : number_format((float) $plan->monthly_amount, 2, '.', ''),
            'duration_months' => $plan->duration_months,
            'includes_construction' => $plan->includes_construction,
        ];
    }
}
