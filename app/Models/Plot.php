<?php

namespace App\Models;

use Database\Factories\PlotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['plot_number', 'reference', 'avenue_id', 'surface_area', 'width', 'length', 'cadastral_reference', 'base_price', 'commercial_status', 'financial_status', 'administrative_status', 'notes'])]
class Plot extends Model
{
    /** @use HasFactory<PlotFactory> */
    use HasFactory, SoftDeletes;

    /** @return BelongsTo<Avenue, $this> */
    public function avenue(): BelongsTo
    {
        return $this->belongsTo(Avenue::class);
    }

    /** @return HasMany<Subscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** @return HasMany<Subscription, $this> */
    public function blockingSubscriptions(): HasMany
    {
        return $this->subscriptions()->whereIn('commercial_status', Subscription::BLOCKING_STATUSES);
    }

    public function hasClosedSubscriptionHistory(): bool
    {
        return $this->subscriptions()
            ->whereIn('commercial_status', ['cancelled', 'terminated', 'completed'])
            ->where(fn (Builder $query): Builder => $query
                ->has('contract')->orHas('payments')->orHas('receipts')->orHas('ancillaryFees'))
            ->exists();
    }

    public function hasOutstandingRefunds(): bool
    {
        return $this->subscriptions()->whereIn('commercial_status', ['cancelled', 'terminated'])
            ->whereHas('payments', fn (Builder $query): Builder => $query->where('status', 'validated'))
            ->get()->contains(fn (Subscription $subscription): bool => $subscription->refundableAmounts() !== []);
    }

    /** @param Builder<Plot> $query */
    #[Scope]
    protected function assignable(Builder $query, bool $includeReserved = false): void
    {
        $query->whereIn('commercial_status', $includeReserved ? ['available', 'reserved'] : ['available'])
            ->whereDoesntHave('blockingSubscriptions');
    }

    protected function casts(): array
    {
        return [
            'surface_area' => 'decimal:2',
            'width' => 'decimal:2',
            'length' => 'decimal:2',
            'base_price' => 'decimal:2',
        ];
    }
}
