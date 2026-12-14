<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Modules\Attendance\Contracts\Services\AttendanceStatusServiceInterface;
use Modules\Attendance\Database\Seeders\AttendanceDatabaseSeeder;
use Modules\Attendance\Models\Attendance;
use Modules\Attendance\Models\AttendanceLocation;
use Modules\Attendance\Models\AttendanceStatus;
use Modules\Attendance\Models\CheckIn;
use Modules\Attendance\Models\CheckOut;
use Modules\DailyReport\Models\DailyReport;
use Modules\Master\Database\Factories\EmployeeFactory;
use Modules\Master\Database\Factories\ShiftFactory;
use Modules\Schedule\Models\Schedule;

beforeEach(function () {
    /** @var \Tests\TestCase $testCase */
    $testCase = $this;
    $testCase->seed(AttendanceDatabaseSeeder::class);
});

function makeAttendanceWindowFixture(string $workDate, string $startTime, string $endTime): array
{
    $employee = EmployeeFactory::new()->create();
    $shift = ShiftFactory::new()->create([
        'start_time' => $startTime,
        'end_time' => $endTime,
    ]);
    $schedule = Schedule::query()->create([
        'employee_id' => $employee->id,
        'date' => $workDate,
        'type' => 'kerja',
        'shift_id' => $shift->id,
        'created_by' => $employee->id,
    ]);
    DailyReport::query()->create([
        'schedule_id' => $schedule->id,
        'title' => 'Laporan shift',
        'submitted_at' => now(),
    ]);
    $location = AttendanceLocation::query()->create([
        'name' => 'Kantor',
        'latitude' => '-6.2000000',
        'longitude' => '106.8166667',
        'radius_meters' => 100,
        'is_active' => true,
    ]);
    $checkIn = CheckIn::query()->create([
        'employee_id' => $employee->id,
        'checked_at' => $workDate . ' ' . $startTime,
        'latitude' => $location->latitude,
        'longitude' => $location->longitude,
        'photo' => 'attendance/check-ins/test.jpg',
        'location_id' => $location->id,
        'distance_meters' => 0,
    ]);
    $attendance = Attendance::query()->create([
        'employee_id' => $employee->id,
        'work_date' => $workDate,
        'shift_id' => $shift->id,
        'check_in_id' => $checkIn->id,
    ]);

    return compact('employee', 'shift', 'schedule', 'location', 'checkIn', 'attendance');
}

function attendanceWindowCheckoutPayload(array $fixture): array
{
    return [
        'attendance_id' => $fixture['attendance']->id,
        'latitude' => '-6.2000000',
        'longitude' => '106.8166667',
        'photo' => UploadedFile::fake()->create('checkout.jpg', 10, 'image/jpeg'),
        'location_id' => $fixture['location']->id,
    ];
}

it('allows checkout on the end date of an overnight shift and marks an early departure', function () {
    Storage::fake('public');
    $this->travelTo(Carbon::parse('2026-12-09 23:00:00'));
    $fixture = makeAttendanceWindowFixture('2026-12-09', '20:00:00', '06:00:00');
    Sanctum::actingAs($fixture['employee']->user);

    $this->post('/api/v1/attendance/check-out', attendanceWindowCheckoutPayload($fixture), [
        'Accept' => 'application/json',
    ])->assertCreated();

    expect($fixture['attendance']->fresh()->status->code)->toBe('PULANG_CEPAT')
        ->and($fixture['attendance']->fresh()->check_out_id)->not->toBeNull();
});

it('allows checkout through the end of the overnight shift end date', function () {
    Storage::fake('public');
    $this->travelTo(Carbon::parse('2026-12-10 23:00:00'));
    $fixture = makeAttendanceWindowFixture('2026-12-09', '20:00:00', '06:00:00');
    Sanctum::actingAs($fixture['employee']->user);

    $this->post('/api/v1/attendance/check-out', attendanceWindowCheckoutPayload($fixture), [
        'Accept' => 'application/json',
    ])->assertCreated();

    expect($fixture['attendance']->fresh()->check_out_id)->not->toBeNull();
});

it('allows a same-day shift checkout until the end of its work date', function () {
    Storage::fake('public');
    $this->travelTo(Carbon::parse('2026-12-09 23:59:00'));
    $fixture = makeAttendanceWindowFixture('2026-12-09', '08:00:00', '16:00:00');
    Sanctum::actingAs($fixture['employee']->user);

    $this->post('/api/v1/attendance/check-out', attendanceWindowCheckoutPayload($fixture), [
        'Accept' => 'application/json',
    ])->assertCreated();

    expect($fixture['attendance']->fresh()->check_out_id)->not->toBeNull();
});

it('marks a previous-day shift as forgotten and rejects a late checkout', function () {
    Storage::fake('public');
    $this->travelTo(Carbon::parse('2026-12-10 00:01:00'));
    $fixture = makeAttendanceWindowFixture('2026-12-09', '08:00:00', '16:00:00');
    Sanctum::actingAs($fixture['employee']->user);

    $this->post('/api/v1/attendance/check-out', attendanceWindowCheckoutPayload($fixture), [
        'Accept' => 'application/json',
    ])->assertUnprocessable()
        ->assertJsonPath('message', 'Tidak ada presensi terbuka yang masih dapat checkout. Batas checkout mungkin sudah lewat.');

    expect($fixture['attendance']->fresh()->status->code)->toBe('LUPA_CHECKOUT')
        ->and($fixture['attendance']->fresh()->check_out_id)->toBeNull()
        ->and(CheckIn::query()->count())->toBe(1)
        ->and(Storage::disk('public')->allFiles('attendance/check-outs'))->toBe([]);
});

it('marks an overnight shift forgotten after the end date has passed', function () {
    Storage::fake('public');
    $this->travelTo(Carbon::parse('2026-12-11 00:01:00'));
    $fixture = makeAttendanceWindowFixture('2026-12-09', '20:00:00', '06:00:00');
    Sanctum::actingAs($fixture['employee']->user);

    $this->post('/api/v1/attendance/check-out', attendanceWindowCheckoutPayload($fixture), [
        'Accept' => 'application/json',
    ])->assertUnprocessable();

    expect($fixture['attendance']->fresh()->status->code)->toBe('LUPA_CHECKOUT')
        ->and($fixture['attendance']->fresh()->check_out_id)->toBeNull();
});

it('blocks a new check-in while an overnight attendance is still within its checkout date', function () {
    Storage::fake('public');
    $this->travelTo(Carbon::parse('2026-12-10 01:00:00'));
    $fixture = makeAttendanceWindowFixture('2026-12-09', '22:00:00', '06:00:00');
    Sanctum::actingAs($fixture['employee']->user);

    $this->post('/api/v1/attendance/check-in', [
        'latitude' => '-6.2000000',
        'longitude' => '106.8166667',
        'photo' => UploadedFile::fake()->create('checkin.jpg', 10, 'image/jpeg'),
        'location_id' => $fixture['location']->id,
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Anda masih memiliki presensi shift sebelumnya yang belum checkout.');

    expect(Attendance::query()->count())->toBe(1)
        ->and(CheckIn::query()->count())->toBe(1)
        ->and(Storage::disk('public')->allFiles('attendance/check-ins'))->toBe([]);
});

it('returns the active overnight checkout action and attendance id for mobile', function () {
    $this->travelTo(Carbon::parse('2026-12-10 01:00:00'));
    $fixture = makeAttendanceWindowFixture('2026-12-09', '22:00:00', '06:00:00');
    Sanctum::actingAs($fixture['employee']->user);

    $this->getJson('/api/v1/attendance/today')
        ->assertOk()
        ->assertJsonPath('available_action', 'check-out')
        ->assertJsonPath('data.attendance_id', $fixture['attendance']->id)
        ->assertJsonPath('data.can_check_out', true);
});

it('allows a new check-in after a same-day shift deadline and marks the old attendance forgotten', function () {
    Storage::fake('public');
    $this->travelTo(Carbon::parse('2026-12-10 08:00:00'));
    $fixture = makeAttendanceWindowFixture('2026-12-09', '08:00:00', '16:00:00');
    Schedule::query()->create([
        'employee_id' => $fixture['employee']->id,
        'date' => '2026-12-10',
        'type' => 'kerja',
        'shift_id' => $fixture['shift']->id,
        'created_by' => $fixture['employee']->id,
    ]);
    Sanctum::actingAs($fixture['employee']->user);

    $this->post('/api/v1/attendance/check-in', [
        'latitude' => '-6.2000000',
        'longitude' => '106.8166667',
        'photo' => UploadedFile::fake()->create('checkin.jpg', 10, 'image/jpeg'),
        'location_id' => $fixture['location']->id,
    ], ['Accept' => 'application/json'])->assertCreated();

    expect($fixture['attendance']->fresh()->status->code)->toBe('LUPA_CHECKOUT')
        ->and(Attendance::query()->whereDate('work_date', '2026-12-10')->exists())->toBeTrue();
});

it('seeds required automatic status codes without overwriting UI-managed labels', function () {
    /** @var \Tests\TestCase $testCase */
    $testCase = $this;
    $testCase->seed(AttendanceDatabaseSeeder::class);
    $forgottenStatus = AttendanceStatus::query()->where('code', 'LUPA_CHECKOUT')->firstOrFail();
    $forgottenStatus->update([
        'name' => 'Belum Checkout',
        'is_active' => false,
    ]);
    $forgottenStatus->delete();

    $testCase->seed(AttendanceDatabaseSeeder::class);

    expect(AttendanceStatus::query()->where('code', 'LUPA_CHECKOUT')->count())->toBe(1)
        ->and(AttendanceStatus::query()->where('code', 'LUPA_CHECKOUT')->value('name'))->toBe('Belum Checkout')
        ->and(AttendanceStatus::query()->where('code', 'LUPA_CHECKOUT')->firstOrFail()->is_active)->toBeTrue()
        ->and(AttendanceStatus::query()->whereIn('code', [
            'HADIR',
            'TERLAMBAT',
            'PULANG_CEPAT',
            'LUPA_CHECKOUT',
        ])->count())->toBe(4);
});

it('prevents system status codes from being changed or deleted in the status UI', function () {
    $status = AttendanceStatus::query()->where('code', 'LUPA_CHECKOUT')->firstOrFail();
    $statusService = app(AttendanceStatusServiceInterface::class);

    expect(fn() => $statusService->update($status->id, [
        'code' => 'CHECKOUT_TERLUPA',
        'name' => $status->name,
        'category' => $status->category,
        'determination_type' => $status->determination_type,
        'is_active' => true,
    ]))->toThrow(ValidationException::class)
        ->and(fn() => $statusService->delete($status->id))->toThrow(ValidationException::class);
});

function makeAttendanceDeviceCheckInFixture(): array
{
    $employee = EmployeeFactory::new()->create();
    $shift = ShiftFactory::new()->create([
        'start_time' => '08:00:00',
        'end_time' => '16:00:00',
    ]);
    $schedule = Schedule::query()->create([
        'employee_id' => $employee->id,
        'date' => today()->toDateString(),
        'type' => 'kerja',
        'shift_id' => $shift->id,
        'created_by' => $employee->id,
    ]);
    $location = AttendanceLocation::query()->create([
        'name' => 'Kantor',
        'latitude' => '-6.2000000',
        'longitude' => '106.8166667',
        'radius_meters' => 100,
        'is_active' => true,
    ]);

    return compact('employee', 'shift', 'schedule', 'location');
}

it('stores the submitted device on check-in', function () {
    Storage::fake('public');
    $fixture = makeAttendanceDeviceCheckInFixture();
    Sanctum::actingAs($fixture['employee']->user);
    $device = 'Samsung SM-A546E (Android 14)';

    $this->post('/api/v1/attendance/check-in', [
        'latitude' => '-6.2000000',
        'longitude' => '106.8166667',
        'photo' => UploadedFile::fake()->create('checkin.jpg', 10, 'image/jpeg'),
        'location_id' => $fixture['location']->id,
        'device' => $device,
    ], ['Accept' => 'application/json'])->assertCreated();

    expect(CheckIn::query()->firstOrFail()->device)->toBe($device);
});

it('falls back to the User-Agent on check-in when device is omitted', function () {
    Storage::fake('public');
    $fixture = makeAttendanceDeviceCheckInFixture();
    Sanctum::actingAs($fixture['employee']->user);
    $userAgent = 'Legacy mobile client';

    $this->post('/api/v1/attendance/check-in', [
        'latitude' => '-6.2000000',
        'longitude' => '106.8166667',
        'photo' => UploadedFile::fake()->create('checkin.jpg', 10, 'image/jpeg'),
        'location_id' => $fixture['location']->id,
    ], ['Accept' => 'application/json', 'User-Agent' => $userAgent])->assertCreated();

    expect(CheckIn::query()->firstOrFail()->device)->toBe($userAgent);
});

it('rejects a check-in device longer than 100 characters', function () {
    Storage::fake('public');
    $fixture = makeAttendanceDeviceCheckInFixture();
    Sanctum::actingAs($fixture['employee']->user);

    $this->post('/api/v1/attendance/check-in', [
        'latitude' => '-6.2000000',
        'longitude' => '106.8166667',
        'photo' => UploadedFile::fake()->create('checkin.jpg', 10, 'image/jpeg'),
        'location_id' => $fixture['location']->id,
        'device' => str_repeat('d', 101),
    ], ['Accept' => 'application/json'])->assertUnprocessable();

    expect(CheckIn::query()->count())->toBe(0);
});

it('stores the submitted device on check-out', function () {
    Storage::fake('public');
    $workDate = today()->toDateString();
    $this->travelTo(Carbon::parse($workDate . ' 12:00:00'));
    $fixture = makeAttendanceWindowFixture($workDate, '08:00:00', '16:00:00');
    Sanctum::actingAs($fixture['employee']->user);
    $device = 'Apple iPhone15,2 (iOS 17.4)';
    $payload = attendanceWindowCheckoutPayload($fixture);
    $payload['device'] = $device;

    $this->post('/api/v1/attendance/check-out', $payload, [
        'Accept' => 'application/json',
    ])->assertCreated();

    expect(CheckOut::query()->firstOrFail()->device)->toBe($device);
});

it('falls back to the User-Agent on check-out when device is omitted', function () {
    Storage::fake('public');
    $workDate = today()->toDateString();
    $this->travelTo(Carbon::parse($workDate . ' 12:00:00'));
    $fixture = makeAttendanceWindowFixture($workDate, '08:00:00', '16:00:00');
    Sanctum::actingAs($fixture['employee']->user);
    $userAgent = 'Legacy mobile client';

    $this->post('/api/v1/attendance/check-out', attendanceWindowCheckoutPayload($fixture), [
        'Accept' => 'application/json',
        'User-Agent' => $userAgent,
    ])->assertCreated();

    expect(CheckOut::query()->firstOrFail()->device)->toBe($userAgent);
});

it('rejects a check-out device longer than 100 characters', function () {
    Storage::fake('public');
    $workDate = today()->toDateString();
    $this->travelTo(Carbon::parse($workDate . ' 12:00:00'));
    $fixture = makeAttendanceWindowFixture($workDate, '08:00:00', '16:00:00');
    Sanctum::actingAs($fixture['employee']->user);
    $payload = attendanceWindowCheckoutPayload($fixture);
    $payload['device'] = str_repeat('d', 101);

    $this->post('/api/v1/attendance/check-out', $payload, [
        'Accept' => 'application/json',
    ])->assertUnprocessable();

    expect(CheckOut::query()->count())->toBe(0);
});
