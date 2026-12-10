<?php

namespace Modules\Security\Rules;

use Illuminate\Validation\Rules\Password;

class RegistrationRules
{
    public static function rules(bool $requireDataConfirmation = false): array
    {
        $rules = [
            'email' => ['required', 'string', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20', 'unique:users,phone'],
            'name' => ['required', 'string', 'max:150'],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ];

        if ($requireDataConfirmation) {
            $rules['accepted_data'] = ['accepted'];
        }

        return $rules;
    }
}
