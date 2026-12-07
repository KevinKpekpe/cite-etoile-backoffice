<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\IdentityChangeRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<IdentityChangeRequest> */
class IdentityChangeRequestFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'requested_by' => User::factory(),
            'original_values' => fn (array $attributes) => Customer::findOrFail($attributes['customer_id'])->only(IdentityChangeRequest::FIELDS),
            'proposed_values' => fn (array $attributes) => array_replace($attributes['original_values'], ['first_name' => 'Corrected']),
            'reason' => 'Correction du prénom sur la pièce d’identité.',
            'status' => 'pending',
        ];
    }
}
