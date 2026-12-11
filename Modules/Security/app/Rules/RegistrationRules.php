<?php

namespace Modules\Security\Rules;

use Illuminate\Validation\Rules\Password;

class RegistrationRules
{
    public static function rules(bool $requireDataConfirmation = false): array
    {
        $rules = [
            'email' => ['required', 'string', 'email', 'max:150', 'unique:users,email'],
            // Format yang sudah dinormalisasi: 08xxxxxxxxxx (9-14 digit)
            'phone' => ['required', 'string', 'regex:/^08[0-9]{7,12}$/', 'unique:users,phone'],
            'name' => ['required', 'string', 'min:2', 'max:150', "regex:/^[\p{L}\p{M}\s.'-]+$/u"],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'after:1900-01-01', 'before:today'],
            // max:72 karena bcrypt hanya membaca 72 byte pertama
            'password' => ['required', 'string', Password::defaults(), 'max:72', 'confirmed'],
        ];

        if ($requireDataConfirmation) {
            $rules['accepted_data'] = ['accepted'];
        }

        return $rules;
    }

    public static function messages(): array
    {
        return [
            'phone.regex' => 'Nomor HP harus diawali 08 dan terdiri dari 9-14 digit.',
            'name.regex' => 'Nama hanya boleh berisi huruf, spasi, titik, apostrof, dan tanda hubung.',
            'date_of_birth.date_format' => 'Format tanggal lahir tidak valid.',
            'date_of_birth.after' => 'Tanggal lahir tidak valid.',
            'accepted_data.accepted' => 'Anda harus menyatakan bahwa data yang diisi sudah benar.',
        ];
    }

    /**
     * Ubah +62812..., 62812..., 0812-... menjadi 0812...
     */
    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '62')) {
            return '0' . substr($digits, 2);
        }

        return $digits;
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public static function normalizeName(string $name): string
    {
        return trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    }
}
