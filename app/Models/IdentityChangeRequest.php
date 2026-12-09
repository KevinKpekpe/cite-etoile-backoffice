<?php

namespace App\Models;

use Database\Factories\IdentityChangeRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string, string|null> $original_values
 * @property array<string, string|null> $proposed_values
 */
#[Fillable(['customer_id', 'requested_by', 'original_values', 'proposed_values', 'reason', 'status', 'reviewed_by', 'reviewed_at', 'review_note'])]
class IdentityChangeRequest extends Model
{
    /** @use HasFactory<IdentityChangeRequestFactory> */
    use HasFactory;

    public const FIELDS = ['first_name', 'last_name', 'middle_name', 'nationality'];

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    protected function casts(): array
    {
        return ['original_values' => 'array', 'proposed_values' => 'array', 'reviewed_at' => 'datetime'];
    }
}
