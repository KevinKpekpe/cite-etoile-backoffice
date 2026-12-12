<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class CustomerUsername
{
    public static function provisional(int $customerId): string
    {
        return 'temp_'.$customerId;
    }

    /** @return list<string|Unique> */
    public static function rules(User $user): array
    {
        return [
            'bail', 'string', 'min:3', 'max:40',
            'regex:/\A(?!temp_)(?!.*[0-9]{5}\z)[a-z][a-z0-9_]*\z/',
            Rule::unique('users', 'username')->ignore($user->id),
        ];
    }
}
