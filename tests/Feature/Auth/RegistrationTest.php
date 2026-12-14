<?php

use Modules\Security\Models\User;
use Modules\Security\Services\RegistrationService;

test('registration screen shows the staged registration flow', function () {
    $this->get('/register')
        ->assertOk()
        ->assertSee('Registrasi Akun')
        ->assertSee('Email')
        ->assertSee('Nomor HP')
        ->assertSee('Data diri')
        ->assertSee('Password')
        ->assertSee('Progres registrasi');
});

test('registration creates an inactive account and generates username from birth day', function () {
    $user = app(RegistrationService::class)->register([
        'name' => 'Angel Putri',
        'date_of_birth' => '1995-05-06',
        'phone' => '081234567890',
        'email' => 'angel@example.com',
        'password' => 'StrongPassword123!',
    ]);

    expect($user->username)->toBe('angel06')
        ->and($user->is_active)->toBeFalse()
        ->and($user->is_self_registered)->toBeTrue()
        ->and($user->name)->toBe('Angel Putri')
        ->and($user->date_of_birth->toDateString())->toBe('1995-05-06')
        ->and($user->phone)->toBe('081234567890');

    $this->assertGuest();
});

test('registration appends a sequence when a generated username is already taken', function () {
    User::factory()->create(['username' => 'angel06']);

    $user = app(RegistrationService::class)->register([
        'name' => 'Angel Putri',
        'date_of_birth' => '1995-05-06',
        'phone' => '081234567891',
        'email' => 'angel.second@example.com',
        'password' => 'StrongPassword123!',
    ]);

    expect($user->username)->toBe('angel06_2');
});
