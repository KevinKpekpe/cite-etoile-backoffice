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
    public const array BLOCKING_STATUSES = ['pending', 'active', 'suspended'];

    /** @use HasFactory<SubscriptionFactory> */
    use HasFactory;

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
