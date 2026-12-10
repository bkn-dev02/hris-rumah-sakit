<?php

namespace Modules\Security\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Carbon;
use Modules\Security\Models\User;

class RegistrationService
{
    public function register(array $data): User
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $username = null;

            try {
                return DB::transaction(function () use ($data, &$username): User {
                    $username = $this->uniqueUsername($data['name'], $data['date_of_birth']);

                    return User::query()->create([
                        'slug' => 'usr_' . Str::ulid(),
                        'name' => trim($data['name']),
                        'date_of_birth' => $data['date_of_birth'],
                        'phone' => trim($data['phone']),
                        'username' => $username,
                        'email' => Str::lower(trim($data['email'])),
                        'password' => $data['password'],
                        'is_active' => false,
                        'is_self_registered' => true,
                    ]);
                });
            } catch (QueryException $exception) {
                if ($username !== null && User::withTrashed()->where('username', $username)->exists()) {
                    continue;
                }

                if (User::withTrashed()->where('email', Str::lower(trim($data['email'])))->exists()) {
                    throw ValidationException::withMessages([
                        'email' => 'Email sudah terdaftar.',
                    ]);
                }

                if (User::withTrashed()->where('phone', trim($data['phone']))->exists()) {
                    throw ValidationException::withMessages([
                        'phone' => 'Nomor HP sudah terdaftar.',
                    ]);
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
        return $this->uniqueUsername($name, $dateOfBirth);
    }

    private function uniqueUsername(string $name, string $dateOfBirth): string
    {
        $firstName = preg_split('/\s+/', trim($name))[0] ?? '';
        $firstName = Str::of($firstName)->ascii()->lower()->replaceMatches('/[^a-z0-9]/', '')->toString();
        $day = Carbon::parse($dateOfBirth)->format('d');
        $firstName = substr($firstName !== '' ? $firstName : 'user', 0, 48);
        $base = $firstName . $day;
        $username = $base;
        $suffix = 2;

        while (User::withTrashed()->where('username', $username)->exists()) {
            $sequence = '_' . $suffix++;
            $username = substr($base, 0, 50 - strlen($sequence)) . $sequence;
        }

        return $username;
    }
}
