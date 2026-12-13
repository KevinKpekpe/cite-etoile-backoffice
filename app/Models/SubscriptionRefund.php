<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['recorded_by', 'amount', 'currency', 'refunded_on', 'method', 'reference', 'proof_path'])]
class SubscriptionRefund extends Model
{
    public const array METHODS = ['cash', 'bank_transfer', 'mobile_money', 'card', 'other'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'refunded_on' => 'date'];
    }
}
