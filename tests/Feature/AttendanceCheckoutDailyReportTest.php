<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Attendance\Models\Attendance;
use Modules\Attendance\Models\AttendanceLocation;
use Modules\Attendance\Models\CheckIn;
use Modules\Attendance\Models\CheckOut;
use Modules\DailyReport\Models\DailyReport;
use Modules\Master\Database\Factories\EmployeeFactory;
use Modules\Master\Database\Factories\ShiftFactory;
use Modules\Master\Models\Employee;
use Modules\Master\Models\Shift;
use Modules\Schedule\Models\Schedule;

function makeCheckoutSchedule(Employee $employee, string $date, Shift $shift): Schedule
{
    return Schedule::query()->create([
        'employee_id' => $employee->id,
        'date' => $date,
        'type' => 'kerja',
        'shift_id' => $shift->id,
        'created_by' => $employee->id,
    ]);
}

function makeOpenAttendanceForCheckout(
    Employee $employee,
    string $workDate,
    Shift $shift,
    AttendanceLocation $location
): Attendance {
    $checkIn = CheckIn::query()->create([
        'employee_id' => $employee->id,
        'checked_at' => $workDate.' '.$shift->start_time->format('H:i:s'),
        'latitude' => $location->latitude,
        'longitude' => $location->longitude,
        'photo' => 'attendance/check-ins/test.jpg',
        'location_id' => $location->id,
        'distance_meters' => 0,
    ]);

    return Attendance::query()->create([
        'employee_id' => $employee->id,
        'work_date' => $workDate,
        'shift_id' => $shift->id,
        'check_in_id' => $checkIn->id,
    ]);
}

it('blocks checkout when the employee only reported for a different date', function () {
    Storage::fake('public');

    $employee = EmployeeFactory::new()->create();
    Sanctum::actingAs($employee->user);
    $shift = ShiftFactory::new()->create();
    $workDate = today()->toDateString();
    $schedule = makeCheckoutSchedule($employee, $workDate, $shift);
    $previousSchedule = makeCheckoutSchedule(
        $employee,
        today()->subDay()->toDateString(),
        $shift
    );
    DailyReport::query()->create([
        'schedule_id' => $previousSchedule->id,
        'title' => 'Laporan kemarin',
        'submitted_at' => now(),
    ]);

    $location = AttendanceLocation::query()->create([
        'name' => 'Kantor',
        'latitude' => '-6.2000000',
        'longitude' => '106.8166667',
        'radius_meters' => 100,
        'is_active' => true,
    ]);
    makeOpenAttendanceForCheckout($employee, $workDate, $shift, $location);

    $this->post('/api/v1/attendance/check-out', [
        'latitude' => '-6.2000000',
        'longitude' => '106.8166667',
        'photo' => UploadedFile::fake()->create('checkout.jpg', 10, 'image/jpeg'),
        'location_id' => $location->id,
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Laporan harian untuk jadwal kerja ini wajib diisi sebelum check-out.');

    expect(DailyReport::query()->where('schedule_id', $schedule->id)->exists())->toBeFalse()
        ->and(CheckOut::query()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles('attendance/check-outs'))->toBe([]);
});

it('blocks checkout when the report belongs to a different shift on the same date', function () {
    Storage::fake('public');

    $employee = EmployeeFactory::new()->create();
    Sanctum::actingAs($employee->user);
    $workShift = ShiftFactory::new()->create();
    $otherShift = ShiftFactory::new()->create();
    $workDate = today()->toDateString();
    $otherSchedule = makeCheckoutSchedule($employee, $workDate, $otherShift);
    DailyReport::query()->create([
        'schedule_id' => $otherSchedule->id,
        'title' => 'Laporan shift lain',
        'submitted_at' => now(),
    ]);

    $location = AttendanceLocation::query()->create([
        'name' => 'Kantor',
        'latitude' => '-6.2000000',
        'longitude' => '106.8166667',
        'radius_meters' => 100,
        'is_active' => true,
    ]);
    makeOpenAttendanceForCheckout($employee, $workDate, $workShift, $location);

    $this->post('/api/v1/attendance/check-out', [
        'latitude' => '-6.2000000',
        'longitude' => '106.8166667',
        'photo' => UploadedFile::fake()->create('checkout.jpg', 10, 'image/jpeg'),
        'location_id' => $location->id,
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Laporan harian untuk jadwal kerja ini wajib diisi sebelum check-out.');

    expect(CheckOut::query()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles('attendance/check-outs'))->toBe([]);
});

it('allows checkout after the report for the matching overnight schedule is submitted', function () {
    Storage::fake('public');

    $workDate = today()->subDay();
    $this->travelTo($workDate->copy()->addDay()->startOfDay()->addHour());

    $employee = EmployeeFactory::new()->create();
    Sanctum::actingAs($employee->user);
    $shift = ShiftFactory::new()->create([
        'start_time' => '22:00:00',
        'end_time' => '06:00:00',
    ]);
    $schedule = makeCheckoutSchedule($employee, $workDate->toDateString(), $shift);
    DailyReport::query()->create([
        'schedule_id' => $schedule->id,
        'title' => 'Laporan shift malam',
        'submitted_at' => now(),
    ]);

    $location = AttendanceLocation::query()->create([
        'name' => 'Kantor',
        'latitude' => '-6.2000000',
        'longitude' => '106.8166667',
        'radius_meters' => 100,
        'is_active' => true,
    ]);
    makeOpenAttendanceForCheckout($employee, $workDate->toDateString(), $shift, $location);

    $this->post('/api/v1/attendance/check-out', [
        'latitude' => '-6.2000000',
        'longitude' => '106.8166667',
        'photo' => UploadedFile::fake()->create('checkout.jpg', 10, 'image/jpeg'),
        'location_id' => $location->id,
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('success', true);

    expect(CheckOut::query()->count())->toBe(1)
        ->and(Attendance::query()->first()->check_out_id)->not->toBeNull()
        ->and(Storage::disk('public')->allFiles('attendance/check-outs'))->toHaveCount(1);
});
