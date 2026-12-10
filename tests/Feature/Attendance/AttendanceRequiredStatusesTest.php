<?php

use Illuminate\Validation\ValidationException;
use Modules\Attendance\Database\Seeders\AttendanceStatusSeeder;
use Modules\Attendance\Models\AttendanceStatus;
use Modules\Attendance\Services\AttendanceStatusService;

test('attendance status seeder includes cuti and keeps system statuses protected', function () {
    app(AttendanceStatusSeeder::class)->run();

    $status = AttendanceStatus::query()->where('code', 'CUTI')->firstOrFail();

    expect($status->name)->toBe('Cuti')
        ->and($status->category)->toBe('exception')
        ->and($status->determination_type)->toBe('manual')
        ->and($status->is_active)->toBeTrue();

    expect(fn () => app(AttendanceStatusService::class)->delete($status->id))
        ->toThrow(ValidationException::class);
});
