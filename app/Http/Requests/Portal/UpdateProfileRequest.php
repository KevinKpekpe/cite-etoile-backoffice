<?php

namespace App\Http\Requests\Portal;

use App\Support\CustomerUsername;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateProfileRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('portal.profile.update') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:50'],
            'secondary_phone' => ['nullable', 'string', 'max:50'],
            'whatsapp' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:190', Rule::unique('users')->ignore($this->user()?->id)],
            'username' => ['sometimes', 'nullable', ...CustomerUsername::rules($this->user())],
            'address' => ['nullable', 'string', 'max:1000'],
            'commune' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:100'],
            'nationality' => ['nullable', 'string', 'max:100'],
            'avatar' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5120'],
            'remove_avatar' => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('username')) {
            $this->merge(['username' => $this->string('username')->trim()->lower()->toString()]);
        }
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['username.unique' => __('auth.username_taken'), 'username.regex' => __('auth.username_format')];
    }

    /** @return array<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $customer = $this->user()->customer()->firstOrFail();

            foreach (['first_name', 'last_name', 'middle_name', 'nationality'] as $field) {
                if ($this->exists($field) && $this->input($field) !== $customer->{$field}) {
                    $validator->errors()->add($field, __('portal.identity_change_requires_staff'));
                }
            }
        }];
    }
}
