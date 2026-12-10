<?php

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Master\Database\Factories\EmploymentStatusFactory;
use Modules\Master\DTOs\EmployeeData;
use Modules\Master\Services\EmployeeService;
use Modules\Security\Models\Role;
use Modules\Security\Models\User;

function registrationPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Angel Test',
        'email' => 'angel.test@example.com',
        'phone' => '081234567890',
        'date_of_birth' => '1995-05-17',
        'password' => 'StrongPassword123!',
        'password_confirmation' => 'StrongPassword123!',
    ], $overrides);
}

test('API registration creates an inactive account and generates username from birth day', function () {
    $this->postJson('/api/v1/register', registrationPayload())
        ->assertCreated()
        ->assertJsonPath('data.username', 'angel17')
        ->assertJsonPath('data.is_active', false)
        ->assertJsonPath('data.status', 'pending_hr_approval');

    $this->assertDatabaseHas('users', [
        'username' => 'angel17',
        'email' => 'angel.test@example.com',
        'phone' => '081234567890',
        'is_active' => false,
        'is_self_registered' => true,
    ]);
});

test('web login rejects inactive accounts', function () {
    User::factory()->create([
        'username' => 'inactive.user',
        'is_active' => false,
    ]);

    $this->post('/login', [
        'login' => 'inactive.user',
        'password' => 'password',
    ])->assertSessionHasErrors('login');

    $this->assertGuest();
    $this->assertDatabaseCount('user_active_sessions', 0);
});

test('admin login redirects to dashboard instead of the intended page', function () {
    $user = User::factory()->create();
    $role = Role::query()->create([
        'name' => 'Admin',
        'code' => 'admin',
        'is_active' => true,
    ]);
    $user->roles()->attach($role);

    $this->withSession(['url.intended' => '/security'])
        ->post('/login', [
            'login' => $user->username,
            'password' => 'password',
        ])
        ->assertRedirect(route('dashboard.index'));
});

test('non-admin login keeps the intended destination', function () {
    $user = User::factory()->create();

    $this->withSession(['url.intended' => '/security'])
        ->post('/login', [
            'login' => $user->username,
            'password' => 'password',
        ])
        ->assertRedirect('/security');
});

test('mobile and web login cannot use the same account at once and logout releases the lock', function () {
    $user = User::factory()->create();

    $mobileLogin = $this->postJson('/api/v1/login', [
        'username' => $user->username,
        'password' => 'password',
    ])->assertOk();

    $token = $mobileLogin->json('data.token');

    $this->post('/login', [
        'login' => $user->username,
        'password' => 'password',
    ])->assertSessionHasErrors('login');

    $this->withToken($token)
        ->postJson('/api/v1/logout')
        ->assertOk();

    expect(DB::table('user_active_sessions')->where('user_id', $user->id)->value('revoked_at'))
        ->not->toBeNull();

    $this->post('/login', [
        'login' => $user->username,
        'password' => 'password',
    ])->assertRedirect(route('dashboard.index', absolute: false));

    $this->assertDatabaseHas('user_active_sessions', [
        'user_id' => $user->id,
        'channel' => 'web',
        'revoked_at' => null,
    ]);

    $this->postJson('/api/v1/login', [
        'username' => $user->username,
        'password' => 'password',
    ])->assertStatus(409);
});

test('mobile remember controls token lifetime', function () {
    $rememberedUser = User::factory()->create();
    $this->postJson('/api/v1/login', [
        'username' => $rememberedUser->username,
        'password' => 'password',
        'remember' => true,
    ])->assertOk();

    $rememberedToken = DB::table('personal_access_tokens')
        ->where('tokenable_id', $rememberedUser->id)
        ->first();

    expect(Carbon::parse($rememberedToken->expires_at)->isBetween(
        now()->addDays(29),
        now()->addDays(30)->addMinute()
    ))->toBeTrue();

    $temporaryUser = User::factory()->create();
    $this->postJson('/api/v1/login', [
        'username' => $temporaryUser->username,
        'password' => 'password',
    ])->assertOk();

    $temporaryToken = DB::table('personal_access_tokens')
        ->where('tokenable_id', $temporaryUser->id)
        ->first();

    expect(Carbon::parse($temporaryToken->expires_at)->isBetween(
        now()->addHours(23),
        now()->addHours(24)->addMinute()
    ))->toBeTrue();
});

test('creating and deactivating an employee synchronizes a self-registered account', function () {
    $user = User::factory()->create([
        'is_active' => false,
        'is_self_registered' => true,
    ]);
    $status = EmploymentStatusFactory::new()->create();
    $data = [
        'user_id' => $user->id,
        'employee_number' => 'EMP-TEST-1',
        'gender' => 'female',
        'employment_status_id' => $status->id,
        'hire_date' => '2025-01-01',
        'is_active' => true,
    ];

    $employee = app(EmployeeService::class)->create(EmployeeData::fromArray($data));

    expect($user->fresh()->is_active)->toBeTrue()
        ->and($employee->name)->toBe($user->name)
        ->and($employee->date_of_birth->toDateString())->toBe($user->date_of_birth->toDateString())
        ->and($employee->phone)->toBe($user->phone);

    expect(Schema::hasColumn('employees', 'name'))->toBeFalse()
        ->and(Schema::hasColumn('employees', 'date_of_birth'))->toBeFalse()
        ->and(Schema::hasColumn('employees', 'phone'))->toBeFalse();

    $data['is_active'] = false;
    app(EmployeeService::class)->update($employee->slug, EmployeeData::fromArray($data));

    expect($user->fresh()->is_active)->toBeFalse();
});
