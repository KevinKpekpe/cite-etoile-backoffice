<?php

namespace App\Http\Requests;

use App\Models\AncillaryFeeType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAncillaryFeeTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('payments.create') ?? false;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $rules = [
            'code' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'string', 'alpha_dash', 'max:64', Rule::unique('ancillary_fee_types', 'code')],
            'name' => ['required', 'string', 'max:150'],
            'default_amount' => ['nullable', 'numeric', 'gt:0', 'max:9999999999.99'],
            'pricing_options' => [$this->route('ancillary_fee_type')?->code === 'development' ? 'required' : 'prohibited', 'array'],
            'pricing_options.cash.total' => ['required_with:pricing_options', 'numeric', 'gt:0', 'max:9999999999.99'],
            'pricing_options.cash.monthly' => ['required_with:pricing_options', 'numeric', 'gt:0', 'max:9999999999.99'],
            'pricing_options.one_year.total' => ['required_with:pricing_options', 'numeric', 'gt:0', 'max:9999999999.99'],
            'pricing_options.one_year.monthly' => ['required_with:pricing_options', 'numeric', 'gt:0', 'max:9999999999.99'],
            'pricing_options.three_years.total' => ['required_with:pricing_options', 'numeric', 'gt:0', 'max:9999999999.99'],
            'pricing_options.three_years.monthly' => ['required_with:pricing_options', 'numeric', 'gt:0', 'max:9999999999.99'],
            'pricing_options.five_years.total' => ['required_with:pricing_options', 'numeric', 'gt:0', 'max:9999999999.99'],
            'pricing_options.five_years.monthly' => ['required_with:pricing_options', 'numeric', 'gt:0', 'max:9999999999.99'],
            'pricing_options.ten_years.total' => ['required_with:pricing_options', 'numeric', 'gt:0', 'max:9999999999.99'],
            'pricing_options.ten_years.monthly' => ['required_with:pricing_options', 'numeric', 'gt:0', 'max:9999999999.99'],
        ];

        foreach ([180, 240] as $duration) {
            $option = 'pricing_options.'.AncillaryFeeType::DEVELOPMENT_OPTIONS[$duration];
            $money = ['nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999999.99'];
            $rules[$option.'.total'] = ["required_with:{$option}.monthly,{$option}.cadastral_months_before_end", ...$money];
            $rules[$option.'.monthly'] = ["required_with:{$option}.total,{$option}.cadastral_months_before_end", ...$money];
            $rules[$option.'.cadastral_months_before_end'] = ["required_with:{$option}.total,{$option}.monthly", 'nullable', 'integer', 'min:0', 'max:'.$duration];
        }

        return $rules;
    }
}
