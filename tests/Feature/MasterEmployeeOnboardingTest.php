<?php

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ViewErrorBag;
use Modules\Attendance\Models\AttendanceLocation;
use Modules\Master\Contracts\Services\EmployeeServiceInterface;
use Modules\Master\Database\Factories\EmploymentStatusFactory;
use Modules\Master\DTOs\EmployeeData;
use Modules\Master\DTOs\InitialEmployeePlacementData;
use Modules\Master\Http\Requests\StoreEmployeeRequest;
use Modules\Master\Models\Department;
use Modules\Master\Models\Employee;
use Modules\Master\Models\Position;
use Modules\Security\Models\Role;
use Modules\Security\Models\User;

function createEmployeeOnboardingData(User $user, int $employmentStatusId): EmployeeData
{
    return EmployeeData::fromArray([
        'user_id' => $user->id,
        'employee_number' => 'EMP-'.fake()->unique()->numerify('#####'),
        'gender' => 'female',
        'employment_status_id' => $employmentStatusId,
        'hire_date' => now()->toDateString(),
    ]);
}

function createPegawaiRole(): Role
{
    return Role::query()->firstOrCreate(
        ['code' => 'pegawai'],
        ['name' => 'Pegawai', 'is_active' => true]
    );
}

it('assigns the pegawai role while preserving existing roles when creating an employee', function () {
    $user = User::factory()->create();
    $adminRole = Role::query()->create([
        'name' => 'Admin',
        'code' => 'admin',
        'is_active' => true,
    ]);
    $user->roles()->attach($adminRole->id);
    createPegawaiRole();
    $employmentStatus = EmploymentStatusFactory::new()->create();

    app(EmployeeServiceInterface::class)->create(
        createEmployeeOnboardingData($user, $employmentStatus->id)
    );

    expect($user->fresh()->roles->pluck('code')->all())
        ->toContain('admin', 'pegawai');
});

it('creates an employee with initial placement and attendance location when supplied', function () {
    $user = User::factory()->create([
        'is_active' => false,
        'is_self_registered' => true,
    ]);
    createPegawaiRole();
    $employmentStatus = EmploymentStatusFactory::new()->create();
    $department = Department::query()->create([
        'name' => 'Unit Rawat Jalan',
        'code' => 'URJ',
        'is_active' => true,
    ]);
    $position = Position::query()->create([
        'name' => 'Perawat',
        'code' => 'PERAWAT',
        'level' => 1,
        'is_active' => true,
    ]);
    $location = AttendanceLocation::query()->create([
        'name' => 'Rumah Sakit',
        'latitude' => -6.2,
        'longitude' => 106.8,
        'radius_meters' => 100,
        'is_active' => true,
    ]);

    $employee = app(EmployeeServiceInterface::class)->create(
        createEmployeeOnboardingData($user, $employmentStatus->id),
        initialPlacement: InitialEmployeePlacementData::fromArray([
            'department_id' => $department->id,
            'position_id' => $position->id,
            'start_date' => now()->toDateString(),
            'notes' => 'Penempatan awal',
        ]),
        attendanceLocationId: $location->id
    );

    expect($employee->attendance_location_id)->toBe($location->id)
        ->and($employee->currentPlacement()?->department_id)->toBe($department->id)
        ->and($employee->currentPlacement()?->position_id)->toBe($position->id)
        ->and($user->fresh()->is_active)->toBeTrue();
});

it('requires placement and attendance location before accepting a new employee', function () {
    $user = User::factory()->create();
    $employmentStatus = EmploymentStatusFactory::new()->create();
    $request = new StoreEmployeeRequest;

    $validator = Validator::make([
        'user_id' => $user->id,
        'employee_number' => 'EMP-TEST-1',
        'gender' => 'female',
        'employment_status_id' => $employmentStatus->id,
        'hire_date' => now()->toDateString(),
    ], $request->rules());

    expect($validator->errors()->keys())
        ->toContain('department_id', 'position_id', 'start_date', 'attendance_location_id');
});

it('renders three sections in the new employee form', function () {
    $html = view('master::employees._form', [
        'employee' => new Employee,
        'isCreate' => true,
        'users' => collect(),
        'employmentStatuses' => collect(),
        'departments' => collect(),
        'positions' => collect(),
        'attendanceLocations' => collect(),
        'errors' => new ViewErrorBag,
    ])->render();

    expect($html)
        ->toContain('data-employee-step="1"')
        ->toContain('data-employee-step="2"')
        ->toContain('data-employee-step="3"')
        ->toContain('name="attendance_location_id" required')
        ->toContain('data-step-next')
        ->toContain('data-step-previous')
        ->toContain('data-step-submit');
});
