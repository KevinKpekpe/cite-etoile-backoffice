<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSubscriptionStatusRequest;
use App\Models\Customer;
use App\Models\Plot;
use App\Models\Subscription;
use App\Services\AuditService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubscriptionStatusController extends Controller
{
    public function __invoke(UpdateSubscriptionStatusRequest $request, Subscription $subscription, AuditService $auditService): RedirectResponse
    {
        $transitions = [
            'draft' => ['pending', 'cancelled'], 'pending' => ['active', 'cancelled'],
            'active' => ['suspended', 'completed', 'terminated'], 'suspended' => ['active', 'terminated'],
            'cancelled' => [], 'terminated' => [], 'completed' => [],
        ];
        $newStatus = $request->string('commercial_status')->toString();

        $plotRetained = DB::transaction(function () use ($request, $subscription, $newStatus, $auditService, $transitions): bool {
            $customer = Customer::withTrashed()->lockForUpdate()->findOrFail($subscription->customer_id);
            $subscription = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
            $oldStatus = $subscription->commercial_status;

            if (! in_array($newStatus, $transitions[$oldStatus], true)) {
                throw ValidationException::withMessages(['commercial_status' => __('Transition de statut non autorisée.')]);
            }

            $plot = Plot::withTrashed()->lockForUpdate()->findOrFail($subscription->plot_id);
            $hasOtherBlockingSubscription = $plot->blockingSubscriptions()->whereKeyNot($subscription->id)->exists();
            $willBlock = in_array($newStatus, Subscription::BLOCKING_STATUSES, true);

            $startsOrResumes = in_array($newStatus, ['pending', 'active'], true);
            if ($startsOrResumes && ($customer->trashed() || $customer->status === 'archived' || $plot->trashed()
                || $hasOtherBlockingSubscription || in_array($plot->commercial_status, ['blocked', 'unavailable'], true)
                || ($oldStatus === 'draft' && ! in_array($plot->commercial_status, ['available', 'reserved'], true)))) {
                throw ValidationException::withMessages(['commercial_status' => __('La parcelle ou le dossier client ne permet pas cette transition.')]);
            }

            try {
                $subscription->update(['commercial_status' => $newStatus]);
            } catch (UniqueConstraintViolationException $exception) {
                if (! str_contains((string) ($exception->errorInfo[2] ?? ''), 'uq_active_subscription_per_plot')) {
                    throw $exception;
                }

                throw ValidationException::withMessages(['commercial_status' => __('Cette parcelle est déjà attribuée.')]);
            }

            $endsAllocation = in_array($newStatus, ['cancelled', 'terminated'], true)
                && in_array($oldStatus, Subscription::BLOCKING_STATUSES, true);
            $canRelease = $endsAllocation && ! $hasOtherBlockingSubscription && ! $plot->trashed()
                && in_array($plot->commercial_status, ['reserved', 'subscribed'], true)
                && ! $subscription->contract()->exists() && ! $subscription->payments()->exists()
                && ! $subscription->receipts()->exists() && ! $subscription->ancillaryFees()->exists();

            if ($willBlock && ! $plot->trashed() && ! in_array($plot->commercial_status, ['blocked', 'unavailable'], true)) {
                $plot->update(['commercial_status' => $newStatus === 'pending' ? 'reserved' : 'subscribed']);
            } elseif ($canRelease) {
                $plot->update(['commercial_status' => 'available']);
            } elseif ($endsAllocation && in_array($plot->commercial_status, ['available', 'reserved'], true)) {
                $plot->update(['commercial_status' => 'subscribed']);
            }

            $auditService->record($request->user(), 'subscription.status_changed', $subscription, ['commercial_status' => $oldStatus], ['commercial_status' => $newStatus], $request);

            return $endsAllocation && ! $canRelease;
        });

        if ($plotRetained) {
            return back()->with('warning', __('Statut mis à jour. La parcelle n’a pas été remise en disponibilité.'));
        }

        return back()->with('status', __('Statut mis à jour.'));
    }
}
