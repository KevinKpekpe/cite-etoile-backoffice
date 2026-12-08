<?php

namespace App\Http\Requests;

use App\Models\ConstructionUpdate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreConstructionUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('subscriptions.update') ?? false;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:10000'],
            'work_date' => ['required', 'date', 'before_or_equal:today'],
            'progress' => ['required', 'integer', 'between:0,100'],
            'status' => ['required', Rule::in(ConstructionUpdate::STATUSES)],
            'started_at' => ['nullable', 'date', 'before_or_equal:today'],
            'estimated_delivery_at' => ['nullable', 'date', 'after_or_equal:started_at'],
            'next_step' => ['nullable', 'string', 'max:2000'],
            'regression_reason' => ['nullable', 'string', 'max:2000'],
            'photos' => ['nullable', 'array', 'max:6'],
            'photos.*' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:5120'],
        ];
    }
}
