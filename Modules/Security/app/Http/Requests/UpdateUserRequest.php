<?php

namespace Modules\Security\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class UpdateUserRequest extends FormRequest
{

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'email' => Str::lower(trim((string) $this->input('email'))),
            'phone' => trim((string) $this->input('phone')),
            'username' => Str::of($this->username)
                ->trim()
                ->lower()
                ->replaceMatches('/\s+/', '.')
                ->toString(),
        ]);
    }

    public function rules(): array
    {
        $slug = $this->route('slug');

        return [
            'username' => [
                'required',
                'string',
                'min:4',
                'max:50',
                'regex:/^[a-z0-9._]+$/',
                Rule::unique('users', 'username')->ignore($slug, 'slug'),
            ],

            'email' => [
                'required',
                'email',
                'max:150',
                Rule::unique('users', 'email')->ignore($slug, 'slug'),
            ],

            'name' => ['required', 'string', 'max:150'],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'phone' => [
                'required',
                'string',
                'max:20',
                Rule::unique('users', 'phone')->ignore($slug, 'slug'),
            ],

            'is_active' => [
                'required',
                'boolean',
            ],
            'roles'    => ['array'],
            'roles.*'  => ['exists:roles,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'username' => 'username',
            'email' => 'email',
            'name' => 'nama',
            'date_of_birth' => 'tanggal lahir',
            'phone' => 'nomor HP',
            'is_active' => 'status aktif',
        ];
    }
}
