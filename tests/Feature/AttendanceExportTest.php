<?php

use Carbon\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Attendance\Exports\AttendanceExport;
use Modules\Attendance\Models\Attendance;
use Modules\Attendance\Models\AttendanceExceptionRequest;
use Modules\Attendance\Models\AttendanceStatus;
use Modules\Master\Database\Factories\DepartmentFactory;
use Modules\Master\Database\Factories\EmployeeFactory;
use Modules\Master\Database\Factories\EmployeePlacementFactory;
use Modules\Master\Database\Factories\PositionFactory;
use Modules\Master\Database\Factories\ShiftFactory;
use Modules\Security\Models\User;

it('shows Excel and PDF export controls on the attendance recap', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('attendance.attendances.index'))
        ->assertOk()
        ->assertSee('Export Excel')
        ->assertSee('Export PDF')
        ->assertSee('Excel Ringkasan')
        ->assertSee('Rentang tanggal')
        ->assertSee('left-1/2 top-1/2')
        ->assertSee('Lihat Preview');
});

it('exports only the selected partial week of a month', function () {
    Excel::fake();

    $user = User::factory()->create();
    $employee = EmployeeFactory::new()->create();
    $shift = ShiftFactory::new()->create();
    $department = DepartmentFactory::new()->create();
    $position = PositionFactory::new()->create();
    EmployeePlacementFactory::new()->create([
        'employee_id' => $employee->id,
        'department_id' => $department->id,
        'position_id' => $position->id,
        'start_date' => '2026-02-01',
        'end_date' => '2026-02-01',
    ]);

    Attendance::create([
        'employee_id' => $employee->id,
        'work_date' => '2026-02-01',
        'shift_id' => $shift->id,
    ]);
    Attendance::create([
        'employee_id' => $employee->id,
        'work_date' => '2026-02-02',
        'shift_id' => $shift->id,
    ]);

    $this->actingAs($user)
        ->get(route('attendance.attendances.export.excel', [
            'period' => 'weekly',
            'month' => 2,
            'year' => 2026,
            'week' => 1,
        ]))
        ->assertOk();

    Excel::assertDownloaded('laporan-presensi-detail-mingguan-2026-02-minggu-1.xlsx', function (AttendanceExport $export) use ($department, $position): bool {
        return $export->startCell() === 'A5'
            && $export->reportPeriodLabel() === 'Periode: Minggu ke-1, Februari 2026 (01 Februari 2026 s.d. 01 Februari 2026)'
            && $export->headings() === [
            'Tanggal',
            'Nama Pegawai',
            'Posisi',
            'Divisi',
            'Jam Masuk',
            'Jam Pulang',
            'Status Absensi',
        ] && $export->query()->get()->map(
            fn(Attendance $attendance) => $attendance->work_date->toDateString()
        )->all() === ['2026-02-01']
            && $export->map($export->query()->first())[2] === $position->name
            && $export->map($export->query()->first())[3] === $department->name;
    });
});

it('generates an Excel download for a date range', function () {
    $user = User::factory()->create();
    $employee = EmployeeFactory::new()->create();
    $shift = ShiftFactory::new()->create();
    $date = Carbon::today()->toDateString();

    Attendance::create([
        'employee_id' => $employee->id,
        'work_date' => $date,
        'shift_id' => $shift->id,
    ]);

    $response = $this->actingAs($user)->get(route('attendance.attendances.export.excel', [
        'period' => 'range',
        'start_date' => $date,
        'end_date' => $date,
    ]));

    $response->assertOk();
    expect($response->headers->get('content-type'))
        ->toContain('spreadsheetml')
        ->and($response->headers->get('content-disposition'))
        ->toContain('laporan-presensi-detail-rentang-tanggal-'.Carbon::parse($date)->format('Ymd'));
});

it('includes the last day when exporting a month', function () {
    Excel::fake();

    $user = User::factory()->create();
    $employee = EmployeeFactory::new()->create();
    $shift = ShiftFactory::new()->create();

    foreach (['2026-03-31', '2026-04-01'] as $date) {
        Attendance::create([
            'employee_id' => $employee->id,
            'work_date' => $date,
            'shift_id' => $shift->id,
        ]);
    }

    $this->actingAs($user)
        ->get(route('attendance.attendances.export.excel', [
            'period' => 'monthly',
            'month' => 3,
            'year' => 2026,
        ]))
        ->assertOk();

    Excel::assertDownloaded('laporan-presensi-detail-bulanan-2026-03.xlsx', fn(AttendanceExport $export) => $export
        ->query()
        ->get()
        ->map(fn(Attendance $attendance) => $attendance->work_date->toDateString())
        ->all() === ['2026-03-31']);
});

it('exports the PDF-style summary to Excel with a distinct filename', function () {
    Excel::fake();

    $user = User::factory()->create();
    $employee = EmployeeFactory::new()->create();
    $department = DepartmentFactory::new()->create();
    $position = PositionFactory::new()->create();
    EmployeePlacementFactory::new()->create([
        'employee_id' => $employee->id,
        'department_id' => $department->id,
        'position_id' => $position->id,
    ]);

    $filters = [
        'month' => now()->month,
        'year' => now()->year,
        'department_id' => 'all',
    ];

    $this->actingAs($user)
        ->get(route('attendance.attendances.export.summary-excel', $filters))
        ->assertOk();

    Excel::assertDownloaded(
        'laporan-presensi-ringkasan-bulanan-excel-'.now()->format('Y-m').'-semua-divisi.xlsx',
        function ($export) use ($employee): bool {
            $row = $export->collection()->first();

            return $export->startCell() === 'A5'
                && $export->reportPeriodLabel() === 'Periode: '.now()->locale('id')->translatedFormat('F Y').' | Divisi: Semua Divisi'
                && $export->headings() === [
                    'Nama Pegawai',
                    'Posisi/Jabatan',
                    'Departemen',
                    'Jumlah Hadir',
                    'Jumlah Izin',
                    'Jumlah Cuti',
                ]
                && $row['employee_name'] === $employee->name;
        }
    );
});

it('rejects a weekly export week beyond the selected month', function () {
    Excel::fake();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('attendance.attendances.index'))
        ->get(route('attendance.attendances.export.excel', [
            'period' => 'weekly',
            'month' => 2,
            'year' => 2026,
            'week' => 6,
        ]))
        ->assertRedirect(route('attendance.attendances.index'))
        ->assertSessionHasErrors('week');
});

it('previews monthly totals for the selected department', function () {
    $user = User::factory()->create();
    $employee = EmployeeFactory::new()->create();
    $department = DepartmentFactory::new()->create();
    $currentDepartment = DepartmentFactory::new()->create();
    $position = PositionFactory::new()->create();
    $shift = ShiftFactory::new()->create();
    $monthEnd = Carbon::now()->subMonth()->endOfMonth();

    EmployeePlacementFactory::new()->create([
        'employee_id' => $employee->id,
        'department_id' => $department->id,
        'position_id' => $position->id,
        'start_date' => '2020-01-01',
        'end_date' => $monthEnd->toDateString(),
    ]);
    EmployeePlacementFactory::new()->create([
        'employee_id' => $employee->id,
        'department_id' => $currentDepartment->id,
        'position_id' => $position->id,
        'start_date' => $monthEnd->copy()->addDay()->toDateString(),
    ]);

    $leaveStatus = AttendanceStatus::create([
        'code' => 'CUTI',
        'name' => 'Cuti',
        'category' => 'exception',
        'determination_type' => 'manual',
        'is_active' => true,
    ]);
    $permissionStatus = AttendanceStatus::create([
        'code' => 'IZIN',
        'name' => 'Izin',
        'category' => 'exception',
        'determination_type' => 'manual',
        'is_active' => true,
    ]);

    Attendance::create([
        'employee_id' => $employee->id,
        'work_date' => $monthEnd->toDateString(),
        'shift_id' => $shift->id,
        'attendance_status_id' => $leaveStatus->id,
    ]);
    AttendanceExceptionRequest::create([
        'employee_id' => $employee->id,
        'work_date' => $monthEnd->toDateString(),
        'attendance_status_id' => $permissionStatus->id,
        'reason' => 'Keperluan keluarga',
        'approval_status' => 'approved',
    ]);

    $filters = [
        'month' => $monthEnd->month,
        'year' => $monthEnd->year,
        'department_id' => $department->id,
    ];

    $this->actingAs($user)
        ->get(route('attendance.attendances.export.pdf.preview', $filters))
        ->assertOk()
        ->assertSee($employee->name)
        ->assertSee($department->name)
        ->assertViewHas('reportRows', function ($rows) use ($employee): bool {
            $row = $rows->first();

            return $row['employee_name'] === $employee->name
                && $row['present_count'] === 0
                && $row['permission_count'] === 1
                && $row['leave_count'] === 1;
        });

    $this->get(route('attendance.attendances.export.pdf', $filters))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertHeaderContains(
            'content-disposition',
            'laporan-presensi-ringkasan-bulanan-pdf-'.sprintf('%04d-%02d', $filters['year'], $filters['month']).'-divisi-'.$department->id.'.pdf'
        );
});
