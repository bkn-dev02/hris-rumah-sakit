<?php

namespace Modules\Security\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Security\Rules\RegistrationRules;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return RegistrationRules::rules();
    }
}
