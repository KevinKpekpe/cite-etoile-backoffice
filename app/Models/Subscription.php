<?php

namespace App\Models;

use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property bool $includes_construction
 */
#[Fillable(['includes_construction', 'subscription_number', 'customer_id', 'plot_id', 'payment_plan_id', 'subscription_date', 'start_date', 'expected_end_date', 'contract_total', 'monthly_amount', 'duration_months', 'development_payment_mode', 'commercial_status', 'financial_status', 'administrative_status', 'created_by'])]
class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use HasFactory;

    public const array BLOCKING_STATUSES = ['pending', 'active', 'suspended'];

    public const array CLOSED_STATUSES = ['completed', 'cancelled', 'terminated'];

    public function isClosed(): bool
    {
        return in_array($this->commercial_status, self::CLOSED_STATUSES, true);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Plot, $this> */
    public function plot(): BelongsTo
    {
        return $this->belongsTo(Plot::class);
    }

    /** @return BelongsTo<PaymentPlan, $this> */
    public function paymentPlan(): BelongsTo
    {
        return $this->belongsTo(PaymentPlan::class);
    }

    /** @return HasOne<Contract, $this> */
    public function contract(): HasOne
    {
        return $this->hasOne(Contract::class);
    }

    /** @return HasMany<Installment, $this> */
    public function installments(): HasMany
    {
        return $this->hasMany(Installment::class);
    }

    /** @return HasMany<AncillaryFee, $this> */
    public function ancillaryFees(): HasMany
    {
        return $this->hasMany(AncillaryFee::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<SubscriptionRefund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(SubscriptionRefund::class);
    }

    public function canEditReservation(): bool
    {
        return $this->commercial_status === 'pending'
            && (float) $this->amount_paid === 0.0
            && ! $this->contract()->where(fn ($query) => $query
                ->where('status', '!=', 'draft')->orWhereNotNull('signed_at')->orWhereNotNull('document_path'))->exists()
            && ! $this->payments()->exists() && ! $this->receipts()->exists()
            && ! $this->refunds()->exists() && ! $this->ancillaryFees()->exists()
            && ! $this->constructionUpdates()->exists()
            && ! $this->installments()->where('amount_paid', '>', 0)->exists();
    }

    /** @return array<string, int> Remaining refundable amounts in cents, by currency. */
    public function refundableAmounts(): array
    {
        $paid = $this->payments()->where('status', 'validated')
            ->selectRaw('currency, SUM(amount) AS total')->groupBy('currency')->pluck('total', 'currency');
        $refunded = $this->refunds()
            ->selectRaw('currency, SUM(amount) AS total')->groupBy('currency')->pluck('total', 'currency');

        $remaining = [];
        foreach ($paid as $currency => $total) {
            $cents = (int) round((float) $total * 100) - (int) round((float) $refunded->get($currency, 0) * 100);
            if ($cents > 0) {
                $remaining[$currency] = $cents;
            }
        }

        return $remaining;
    }

    /** @return HasMany<Receipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class);
    }

    /** @return HasMany<ConstructionUpdate, $this> */
    public function constructionUpdates(): HasMany
    {
        return $this->hasMany(ConstructionUpdate::class);
    }

    protected function casts(): array
    {
        return [
            'includes_construction' => 'boolean',
            'subscription_date' => 'date',
            'start_date' => 'date',
            'expected_end_date' => 'date',
            'contract_total' => 'decimal:2',
            'monthly_amount' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'balance' => 'decimal:2',
        ];
    }
}
