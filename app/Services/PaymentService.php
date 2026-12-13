<?php

namespace App\Services;

use App\Models\AncillaryFee;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(private InstallmentScheduleService $scheduleService, private ReceiptService $receiptService, private AuditService $auditService, private SettingService $settings, private ReferenceGenerator $references, private AncillaryFeeService $ancillaryFeeService) {}

    /** @param array<string, mixed> $data */
    public function record(Subscription $subscription, User $user, array $data): Payment
    {
        return DB::transaction(function () use ($subscription, $user, $data): Payment {
            $existing = Payment::query()->where('idempotency_key', $data['idempotency_key'])->first();

            if ($existing !== null) {
                return $existing;
            }

            $subscription = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
            if (in_array($subscription->commercial_status, ['completed', 'cancelled', 'terminated'], true)) {
                throw ValidationException::withMessages(['amount' => __('Cette souscription est clôturée. Aucun paiement n’est possible.')]);
            }

            $plotToActivate = null;
            if ($subscription->commercial_status === 'pending') {
                $plotToActivate = $subscription->plot()->lockForUpdate()->first();
                if ($plotToActivate === null || in_array($plotToActivate->commercial_status, ['blocked', 'unavailable'], true)) {
                    throw ValidationException::withMessages(['amount' => __('La parcelle ne permet pas l’activation de cette souscription.')]);
                }
            }

            $amountCents = $this->toCents($data['amount']);

            if ($amountCents > $this->toCents($subscription->balance)) {
                throw ValidationException::withMessages(['amount' => __('Le montant dépasse le solde de la souscription.')]);
            }

            if (! $this->settings->boolean('subscription', 'allow_partial_payment', true)) {
                $this->ensurePaymentIsNotPartial($subscription, $amountCents);
            }

            if (! $this->settings->boolean('subscription', 'allow_advance_payment', true)) {
                $dueCents = $subscription->installments()->whereDate('due_date', '<=', now())->get()->sum(fn ($installment): int => $this->toCents($installment->balance));
                if ($subscription->duration_months > 0 && $amountCents > $dueCents) {
                    throw ValidationException::withMessages(['amount' => __('Les paiements anticipés sont désactivés.')]);
                }
            }

            if ($subscription->duration_months > 0) {
                $this->scheduleService->generate($subscription);
            }

            $payment = Payment::query()->create([
                ...$data, 'payment_reference' => $this->references->generate(Payment::class, 'payment_reference', 'payment', 'PAY'),
                'customer_id' => $subscription->customer_id, 'subscription_id' => $subscription->id,
                'status' => 'validated', 'received_by' => $user->id,
            ]);

            $remainingCents = $amountCents;
            $installments = $subscription->installments()->whereRaw('amount_paid < amount_due')->orderBy('due_date')->orderBy('installment_number')->lockForUpdate()->get();

            foreach ($installments as $installment) {
                if ($remainingCents === 0) {
                    break;
                }

                $allocationCents = min($remainingCents, $this->toCents($installment->balance));
                $payment->allocations()->create(['installment_id' => $installment->id, 'amount' => $this->fromCents($allocationCents)]);
                $installment->update(['amount_paid' => $this->fromCents($this->toCents($installment->amount_paid) + $allocationCents)]);
                $remainingCents -= $allocationCents;
            }

            if ($subscription->duration_months > 0 && $remainingCents > 0) {
                throw ValidationException::withMessages(['amount' => __('Le montant ne peut pas être entièrement affecté à l’échéancier.')]);
            }

            $this->recalculate($subscription);
            $this->scheduleService->refreshStatuses($subscription);

            // Premier paiement sur une souscription en attente : activation automatique.
            if ($plotToActivate !== null) {
                $subscription->update(['commercial_status' => 'active']);
                $plotToActivate->update(['commercial_status' => 'subscribed']);
                $this->auditService->record($user, 'subscription.activated', $subscription, ['commercial_status' => 'pending'], ['commercial_status' => 'active']);
            }

            $this->receiptService->createForPayment($payment, $user);
            $this->auditService->record($user, 'payment.created', $payment, null, ['status' => $payment->status, 'amount' => $payment->amount, 'subscription_id' => $subscription->id]);

            return $payment->load('allocations.installment');
        }, 3);
    }

    /** @param array<string, mixed> $data */
    public function recordAncillaryFee(AncillaryFee $fee, User $user, array $data): Payment
    {
        return DB::transaction(function () use ($fee, $user, $data): Payment {
            $existing = Payment::query()->where('idempotency_key', $data['idempotency_key'])->first();

            if ($existing !== null) {
                if ($existing->ancillary_fee_id !== $fee->id) {
                    throw ValidationException::withMessages(['idempotency_key' => __('Cette clé a déjà été utilisée pour un autre paiement.')]);
                }

                return $existing;
            }

            $subscription = Subscription::query()->lockForUpdate()->findOrFail($fee->subscription_id);
            if (in_array($subscription->commercial_status, ['cancelled', 'terminated'], true)) {
                throw ValidationException::withMessages(['amount' => __('Cette souscription est clôturée. Aucun paiement n’est possible.')]);
            }

            $fee = AncillaryFee::query()->lockForUpdate()->findOrFail($fee->id);
            $amountCents = $this->toCents($data['amount']);
            $balanceCents = $this->toCents($fee->balance);

            if ($balanceCents <= 0) {
                throw ValidationException::withMessages(['amount' => __('Ce frais est déjà intégralement réglé.')]);
            }

            if ($amountCents > $balanceCents) {
                throw ValidationException::withMessages(['amount' => __('Le montant dépasse le solde du frais.')]);
            }

            if (! $this->settings->boolean('subscription', 'allow_partial_payment', true) && $amountCents !== $balanceCents) {
                throw ValidationException::withMessages(['amount' => __('Les paiements partiels sont désactivés.')]);
            }

            if (! $this->settings->boolean('subscription', 'allow_advance_payment', true) && $fee->due_date->isFuture()) {
                throw ValidationException::withMessages(['amount' => __('Les paiements anticipés sont désactivés.')]);
            }

            $payment = Payment::query()->create([
                ...$data,
                'payment_reference' => $this->references->generate(Payment::class, 'payment_reference', 'payment', 'PAY'),
                'customer_id' => $subscription->customer_id,
                'subscription_id' => $fee->subscription_id,
                'ancillary_fee_id' => $fee->id,
                'status' => 'validated',
                'received_by' => $user->id,
            ]);

            $fee->update([
                'amount_paid' => $this->fromCents($this->toCents($fee->amount_paid) + $amountCents),
                'paid_at' => $amountCents === $balanceCents ? $data['payment_date'] : null,
            ]);
            $this->ancillaryFeeService->refreshStatus($fee);

            $this->receiptService->createForPayment($payment, $user);
            $this->auditService->record($user, 'ancillary_fee.payment.created', $payment, null, [
                'status' => $payment->status,
                'amount' => $payment->amount,
                'ancillary_fee_id' => $fee->id,
            ]);

            return $payment->load('ancillaryFee', 'receipt');
        }, 3);
    }

    public function reverse(Payment $payment, User $user, string $reason): Payment
    {
        return DB::transaction(function () use ($payment, $user, $reason): Payment {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status !== 'validated') {
                throw ValidationException::withMessages(['reason' => __('Seul un paiement validé peut être extourné.')]);
            }

            $subscription = Subscription::query()->lockForUpdate()->findOrFail($payment->subscription_id);
            if ($subscription->refunds()->where('currency', $payment->currency)->exists()) {
                throw ValidationException::withMessages(['reason' => __('Un remboursement a déjà été enregistré dans cette devise.')]);
            }

            if ($payment->ancillary_fee_id !== null) {
                $fee = AncillaryFee::query()->lockForUpdate()->findOrFail($payment->ancillary_fee_id);
                $newPaidCents = $this->toCents($fee->amount_paid) - $this->toCents($payment->amount);
                $fee->update(['amount_paid' => $this->fromCents($newPaidCents), 'paid_at' => null]);
                $this->ancillaryFeeService->refreshStatus($fee);
            } else {
                foreach ($payment->allocations()->with('installment')->lockForUpdate()->get() as $allocation) {
                    $newPaidCents = $this->toCents($allocation->installment->amount_paid) - $this->toCents($allocation->amount);
                    $allocation->installment->update(['amount_paid' => $this->fromCents($newPaidCents), 'paid_at' => null]);
                }
            }

            $oldValues = $payment->only(['status', 'reversal_reason', 'reversed_by', 'reversed_at']);
            $payment->update(['status' => 'reversed', 'reversal_reason' => $reason, 'reversed_by' => $user->id, 'reversed_at' => now()]);
            $this->receiptService->cancelForPayment($payment);
            if ($payment->ancillary_fee_id === null) {
                $this->recalculate($subscription);
                $this->scheduleService->refreshStatuses($subscription);
            }
            $this->auditService->record($user, 'payment.reversed', $payment, $oldValues, $payment->only(['status', 'reversal_reason', 'reversed_by', 'reversed_at']));

            return $payment->refresh();
        }, 3);
    }

    private function recalculate(Subscription $subscription): void
    {
        $paid = Payment::query()->where('subscription_id', $subscription->id)->whereNull('ancillary_fee_id')->where('status', 'validated')->sum('amount');
        $paidCents = $this->toCents($paid);
        $totalCents = $this->toCents($subscription->contract_total);
        $status = match (true) {
            $paidCents === 0 => 'unpaid', $paidCents >= $totalCents => 'paid', default => 'partially_paid',
        };

        DB::table('subscriptions')->where('id', $subscription->id)->update(['amount_paid' => $this->fromCents($paidCents), 'financial_status' => $status]);
        $subscription->plot()->update(['financial_status' => $status === 'paid' ? 'paid' : $status]);
        $subscription->refresh();
    }

    private function ensurePaymentIsNotPartial(Subscription $subscription, int $amountCents): void
    {
        if ($subscription->duration_months === 0 && $amountCents !== $this->toCents($subscription->balance)) {
            throw ValidationException::withMessages(['amount' => __('Les paiements partiels sont désactivés.')]);
        }

        $remaining = $amountCents;
        foreach ($subscription->installments()->whereRaw('amount_paid < amount_due')->orderBy('due_date')->get() as $installment) {
            $balance = $this->toCents($installment->balance);
            if ($remaining < $balance) {
                throw ValidationException::withMessages(['amount' => __('Les paiements partiels sont désactivés.')]);
            }
            $remaining -= $balance;
            if ($remaining === 0) {
                return;
            }
        }
    }

    private function toCents(string|float|int $amount): int
    {
        $amount = number_format((float) $amount, 2, '.', '');
        [$units, $decimals] = explode('.', $amount);

        return ((int) $units * 100) + (int) $decimals;
    }

    private function fromCents(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }
}
