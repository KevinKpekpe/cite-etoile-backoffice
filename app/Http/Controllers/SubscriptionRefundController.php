<?php

namespace App\Http\Controllers;

use App\Models\Subscription;
use App\Models\SubscriptionRefund;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SubscriptionRefundController extends Controller
{
    public function store(Request $request, Subscription $subscription, AuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'refund_amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999999.99'],
            'refund_currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'refunded_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'refund_method' => ['required', Rule::in(SubscriptionRefund::METHODS)],
            'refund_reference' => ['required', 'string', 'max:150'],
            'refund_proof' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $proofPath = $request->file('refund_proof')->store('subscription-refunds', 'local');
        if ($proofPath === false) {
            throw ValidationException::withMessages(['refund_proof' => __('Le justificatif n’a pas pu être enregistré.')]);
        }

        try {
            DB::transaction(function () use ($request, $subscription, $audit, $validated, $proofPath): void {
                $subscription = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
                if (! in_array($subscription->commercial_status, ['terminated', 'cancelled'], true)) {
                    throw ValidationException::withMessages(['refund_amount' => __('Résiliez ou annulez d’abord la souscription.')]);
                }

                $currency = $validated['refund_currency'];
                $reference = $validated['refund_reference'];
                if ($subscription->refunds()->where('currency', $currency)->where('reference', $reference)->exists()) {
                    throw ValidationException::withMessages(['refund_reference' => __('Cette référence de remboursement existe déjà.')]);
                }

                if ((int) round((float) $validated['refund_amount'] * 100) > ($subscription->refundableAmounts()[$currency] ?? 0)) {
                    throw ValidationException::withMessages(['refund_amount' => __('Le montant dépasse le solde remboursable dans cette devise.')]);
                }

                $refund = $subscription->refunds()->create([
                    'amount' => $validated['refund_amount'], 'currency' => $currency,
                    'refunded_on' => $validated['refunded_on'], 'method' => $validated['refund_method'],
                    'reference' => $reference, 'proof_path' => $proofPath, 'recorded_by' => $request->user()->id,
                ]);

                $audit->record($request->user(), 'subscription.refund_recorded', $subscription, null, [
                    'refund_id' => $refund->id, 'amount' => $refund->amount, 'currency' => $currency, 'reference' => $reference,
                ], $request);
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($proofPath);
            throw $exception;
        }

        return redirect()->route('subscriptions.show', $subscription)->with('status', __('Remboursement enregistré.'));
    }

    public function download(Subscription $subscription, int $refund): StreamedResponse
    {
        $record = $subscription->refunds()->findOrFail($refund);
        abort_unless(Storage::disk('local')->exists($record->proof_path), 404);

        return Storage::disk('local')->download($record->proof_path);
    }
}
