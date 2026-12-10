<?php

use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Attendance\Models\CheckIn;
use Modules\Master\Database\Factories\DepartmentFactory;
use Modules\Master\Database\Factories\EmployeeFactory;
use Modules\Master\Database\Factories\EmployeePlacementFactory;
use Modules\Master\Database\Factories\ShiftFactory;
use Modules\Schedule\Contracts\Services\SpCandidateServiceInterface;
use Modules\Schedule\Models\Schedule;
use Modules\Schedule\Models\SpCandidate;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function makeSpCandidateComplianceContext(): array
{
    $employee = EmployeeFactory::new()->create();
    $department = DepartmentFactory::new()->create();
    EmployeePlacementFactory::new()->create([
        'employee_id' => $employee->id,
        'department_id' => $department->id,
    ]);

    $shift = ShiftFactory::new()->create(['start_time' => '08:00:00']);
    $date = Carbon::today();

    return [$employee, $shift, $date];
}

function createNormalCheckIn(int $employeeId, Carbon $checkedAt): CheckIn
{
    return CheckIn::create([
        'employee_id' => $employeeId,
        'type' => 'normal',
        'checked_at' => $checkedAt,
        'latitude' => '-6.2000000',
        'longitude' => '106.8166667',
        'photo' => 'attendance/check-ins/selfie.jpg',
    ]);
}

it('does not create an SP candidate for a normal check-in within the first 30 minutes', function () {
    [$employee, $shift, $date] = makeSpCandidateComplianceContext();
    createNormalCheckIn($employee->id, $date->copy()->setTime(8, 30));

    $candidate = app(SpCandidateServiceInterface::class)
        ->runCheck($employee->id, $date, $shift->id);

    expect($candidate)->toBeNull()
        ->and(SpCandidate::count())->toBe(0);
});

it('creates an SP candidate when the normal check-in is after the first 30 minutes', function () {
    [$employee, $shift, $date] = makeSpCandidateComplianceContext();
    createNormalCheckIn($employee->id, $date->copy()->setTime(8, 31));

    $candidate = app(SpCandidateServiceInterface::class)
        ->runCheck($employee->id, $date, $shift->id);

    expect($candidate)->toBeInstanceOf(SpCandidate::class)
        ->and($candidate->status)->toBe('candidate');
});

it('creates an SP candidate for a late check-in when the compliance command has not run yet', function () {
    [$employee, $shift, $date] = makeSpCandidateComplianceContext();
    $checkedInAt = $date->copy()->setTime(8, 31);
    createNormalCheckIn($employee->id, $checkedInAt);

    app(SpCandidateServiceInterface::class)
        ->handleLateCheckin($employee->id, $date, $shift->id, $checkedInAt);

    $candidate = SpCandidate::first();
    expect($candidate)->not->toBeNull()
        ->and($candidate->status)->toBe('pending_decision')
        ->and($candidate->late_checkin_at->toDateTimeString())->toBe($checkedInAt->toDateTimeString());
});

it('does not create an SP candidate while an emergency check-in is pending', function () {
    [$employee, $shift, $date] = makeSpCandidateComplianceContext();
    CheckIn::create([
        'employee_id' => $employee->id,
        'type' => 'emergency',
        'checked_at' => $date->copy()->setTime(8, 31),
        'latitude' => '-6.2000000',
        'longitude' => '106.8166667',
        'photo' => 'attendance/emergency/selfie.jpg',
        'emergency_status' => 'pending',
        'created_at' => $date->copy()->subDay(),
        'updated_at' => $date->copy()->subDay(),
    ]);

    $candidate = app(SpCandidateServiceInterface::class)
        ->runCheck($employee->id, $date, $shift->id);

    expect($candidate)->toBeNull()
        ->and(SpCandidate::count())->toBe(0);
});

it('runs the compliance check starting 30 minutes after shift start', function () {
    $employee = EmployeeFactory::new()->create();
    $shift = ShiftFactory::new()->create(['start_time' => '08:00:00']);
    Schedule::create([
        'employee_id' => $employee->id,
        'date' => Carbon::today(),
        'type' => 'kerja',
        'shift_id' => $shift->id,
    ]);

    $futureEmployee = EmployeeFactory::new()->create();
    $futureShift = ShiftFactory::new()->create(['start_time' => '09:00:00']);
    Schedule::create([
        'employee_id' => $futureEmployee->id,
        'date' => Carbon::today(),
        'type' => 'kerja',
        'shift_id' => $futureShift->id,
    ]);

    $inactiveEmployee = EmployeeFactory::new()->create(['is_active' => false]);
    $inactiveShift = ShiftFactory::new()->create(['start_time' => '07:00:00']);
    Schedule::create([
        'employee_id' => $inactiveEmployee->id,
        'date' => Carbon::today(),
        'type' => 'kerja',
        'shift_id' => $inactiveShift->id,
    ]);

    $date = Carbon::today();
    $spCandidateService = Mockery::mock(SpCandidateServiceInterface::class);
    $spCandidateService->shouldReceive('runCheck')
        ->once()
        ->with($employee->id, Mockery::type(Carbon::class), $shift->id)
        ->andReturn(null);
    app()->instance(SpCandidateServiceInterface::class, $spCandidateService);

    $this->travelTo($date->copy()->setTime(8, 29));
    $this->artisan('schedule:check-compliance')->assertExitCode(0);

    $this->travelTo($date->copy()->setTime(8, 30));
    $this->artisan('schedule:check-compliance')->assertExitCode(0);
});
