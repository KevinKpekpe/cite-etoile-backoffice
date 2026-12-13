<?php

namespace App\Services;

use App\Models\Subscription;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

class SubscriptionAllocation
{
    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): Subscription
    {
        try {
            return Subscription::query()->create($attributes);
        } catch (UniqueConstraintViolationException $exception) {
            if (! str_contains((string) ($exception->errorInfo[2] ?? ''), 'uq_active_subscription_per_plot')) {
                throw $exception;
            }

            throw ValidationException::withMessages(['plot_id' => __('Cette parcelle est déjà attribuée.')]);
        }
    }
}
