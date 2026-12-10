<?php

use Modules\Attendance\Models\Attendance;
use Modules\Attendance\Repositories\AttendanceRepository;
use Modules\Master\Database\Factories\EmployeeFactory;
use Modules\Master\Database\Factories\ShiftFactory;

it('returns today attendance ids keyed by employee id', function () {
    $employeeWithAttendance = EmployeeFactory::new()->create();
    $employeeWithoutAttendance = EmployeeFactory::new()->create();
    $shift = ShiftFactory::new()->create();

    $attendance = Attendance::create([
        'employee_id' => $employeeWithAttendance->id,
        'work_date' => today()->toDateString(),
        'shift_id' => $shift->id,
    ]);

    $attendanceIds = app(AttendanceRepository::class)->getAttendanceIdsForEmployeesToday([
        $employeeWithAttendance->id,
        $employeeWithoutAttendance->id,
    ]);

    expect($attendanceIds[$employeeWithAttendance->id])->toBe($attendance->id)
        ->and($attendanceIds)->not->toHaveKey($employeeWithoutAttendance->id);
});
