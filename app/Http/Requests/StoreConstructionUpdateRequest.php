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
            'progress' => self::progressRules($this->input('status')),
            'status' => ['required', Rule::in(ConstructionUpdate::STATUSES)],
            'started_at' => ['nullable', 'date', 'before_or_equal:today'],
            'estimated_delivery_at' => ['nullable', 'date', Rule::when($this->filled('started_at'), 'after_or_equal:started_at')],
            'next_step' => ['nullable', 'string', 'max:2000'],
            'regression_reason' => ['nullable', 'string', 'max:2000'],
            'photos' => ['nullable', 'array', 'max:6'],
            'photos.*' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:5120'],
        ];
    }

    /** @return array<mixed> */
    public static function progressRules(mixed $status): array
    {
        return ['required', 'integer', 'between:0,100',
            Rule::when(in_array($status, ['completed', 'delivered'], true), 'in:100'),
            Rule::when($status === 'not_started', 'in:0'),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['progress.in' => __('construction.status_progress_mismatch')];
    }
}
