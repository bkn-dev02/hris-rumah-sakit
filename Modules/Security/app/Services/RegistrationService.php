<?php

namespace Modules\Security\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Security\Models\User;
use Modules\Security\Rules\RegistrationRules;

class RegistrationService
{
    /** Gelar yang dilewati saat membentuk username dari nama depan. */
    private const TITLES = ['dr', 'drg', 'drs', 'dra', 'ir', 'prof', 'h', 'hj', 'ns', 'apt', 'bd', 'sp', 'mr', 'mrs', 'ms'];

    public function register(array $data): User
    {
        $name = RegistrationRules::normalizeName($data['name']);
        $email = RegistrationRules::normalizeEmail($data['email']);
        $phone = RegistrationRules::normalizePhone($data['phone']);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $username = null;

            try {
                return DB::transaction(function () use ($data, $name, $email, $phone, &$username): User {
                    $username = $this->uniqueUsername($name, $data['date_of_birth']);

                    return User::query()->create([
                        'slug' => 'usr_' . Str::ulid(),
                        'name' => $name,
                        'date_of_birth' => $data['date_of_birth'],
                        'phone' => $phone,
                        'username' => $username,
                        'email' => $email,
                        // Hash eksplisit. Cast 'hashed' di Laravel 11 tidak akan meng-hash dua kali.
                        'password' => Hash::make($data['password']),
                        'is_active' => false,
                        'is_self_registered' => true,
                    ]);
                });
            } catch (QueryException $exception) {
                if ($username !== null && User::withTrashed()->where('username', $username)->exists()) {
                    continue; // username keduluan pendaftar lain, coba lagi
                }

                if (User::withTrashed()->where('email', $email)->exists()) {
                    throw ValidationException::withMessages(['email' => 'Email sudah terdaftar.']);
                }

                if (User::withTrashed()->where('phone', $phone)->exists()) {
                    throw ValidationException::withMessages(['phone' => 'Nomor HP sudah terdaftar.']);
                }

                throw $exception;
            }
        }

        throw ValidationException::withMessages([
            'name' => 'Username otomatis tidak dapat dibuat. Silakan hubungi administrator.',
        ]);
    }

    public function previewUsername(string $name, string $dateOfBirth): string
    {
        return $this->uniqueUsername(RegistrationRules::normalizeName($name), $dateOfBirth);
    }

    private function uniqueUsername(string $name, string $dateOfBirth): string
    {
        $base = $this->baseUsername($name, $dateOfBirth);

        // Satu query untuk semua username berawalan sama (base hanya berisi a-z0-9, aman untuk LIKE).
        $taken = User::withTrashed()
            ->where('username', 'like', $base . '%')
            ->pluck('username')
            ->mapWithKeys(fn($u) => [Str::lower($u) => true])
            ->all();

        $username = $base;
        $suffix = 2;

        // base maksimal 42 karakter, jadi base + '_99999' tetap di bawah 50.
        while (isset($taken[$username])) {
            $username = $base . '_' . $suffix++;
        }

        return $username;
    }

    private function baseUsername(string $name, string $dateOfBirth): string
    {
        $first = '';

        foreach (preg_split('/\s+/', trim($name)) ?: [] as $token) {
            $clean = Str::of($token)->ascii()->lower()->replaceMatches('/[^a-z0-9]/', '')->toString();

            if ($clean === '' || in_array($clean, self::TITLES, true)) {
                continue;
            }

            $first = $clean;
            break;
        }

        $first = substr($first !== '' ? $first : 'user', 0, 40);

        return $first . Carbon::parse($dateOfBirth)->format('d');
    }
}
