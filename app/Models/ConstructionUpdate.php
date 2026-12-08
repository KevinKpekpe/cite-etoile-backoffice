<?php

namespace App\Models;

use Database\Factories\ConstructionUpdateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['subscription_id', 'created_by', 'published_by', 'title', 'description', 'work_date', 'progress', 'status', 'started_at', 'estimated_delivery_at', 'next_step', 'regression_reason', 'photos', 'published_at', 'publication_order'])]
class ConstructionUpdate extends Model
{
    /** @use HasFactory<ConstructionUpdateFactory> */
    use HasFactory;

    public const STATUSES = ['not_started', 'in_progress', 'suspended', 'completed', 'delivered'];

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    protected function casts(): array
    {
        return ['progress' => 'integer', 'photos' => 'array', 'work_date' => 'date', 'started_at' => 'date', 'estimated_delivery_at' => 'date', 'published_at' => 'datetime'];
    }
}
