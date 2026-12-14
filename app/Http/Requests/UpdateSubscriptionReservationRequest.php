<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSubscriptionReservationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('subscriptions.update') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'plot_id' => ['required', 'integer', 'exists:plots,id'],
            'payment_plan_id' => ['required', 'integer', 'exists:payment_plans,id'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'development_payment_mode' => ['required', 'in:total,monthly'],
            'new_price' => [$this->user()?->can('payments.cancel') ? 'nullable' : 'prohibited', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999999.99'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
