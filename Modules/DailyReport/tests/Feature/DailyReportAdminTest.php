<?php

use Modules\DailyReport\Contracts\Services\DailyReportServiceInterface;
use Modules\DailyReport\Models\DailyReport;
use Modules\Master\Database\Factories\DepartmentFactory;
use Modules\Master\Database\Factories\EmployeeFactory;
use Modules\Master\Database\Factories\PositionFactory;
use Modules\Master\Database\Factories\ShiftFactory;
use Modules\Master\Models\Department;
use Modules\Master\Models\Employee;
use Modules\Master\Models\EmployeePlacement;
use Modules\Master\Models\Position;
use Modules\Master\Models\Shift;
use Modules\Schedule\Models\Schedule;
use Modules\Security\Models\Permission;
use Modules\Security\Models\Role;
use Modules\Security\Models\User;

function adminUserWithReportPermission(): User
{
    $permission = Permission::firstOrCreate(
        ['code' => 'daily-reports.view'],
        ['module' => 'DailyReport', 'name' => 'Lihat Laporan Pegawai', 'is_active' => true]
    );

    $role = Role::firstOrCreate(
        ['code' => 'admin'],
        ['name' => 'Admin', 'is_active' => true]
    );
    $role->permissions()->syncWithoutDetaching([$permission->id]);

    $user = User::factory()->create();
    $user->roles()->attach($role->id);

    return $user;
}

function makeEmployeeInDepartment(string $name, ?Department $department = null, ?Position $position = null): Employee
{
    $employee = EmployeeFactory::new()->create(['name' => $name]);

    EmployeePlacement::create([
        'employee_id' => $employee->id,
        'department_id' => $department?->id ?? DepartmentFactory::new()->create()->id,
        'position_id' => $position?->id ?? PositionFactory::new()->create()->id,
        'placement_type' => 'initial',
        'start_date' => '2020-01-01',
        'end_date' => null,
    ]);

    return $employee->fresh();
}

function makeReportFor(Employee $employee, string $date, string $title, ?Shift $shift = null, string $type = 'kerja'): DailyReport
{
    $schedule = Schedule::create([
        'employee_id' => $employee->id,
        'date' => $date,
        'type' => $type,
        'shift_id' => $type === 'kerja' ? ($shift?->id ?? ShiftFactory::new()->create()->id) : null,
        'created_by' => null,
    ]);

    return DailyReport::create([
        'schedule_id' => $schedule->id,
        'title' => $title,
        'submitted_at' => now(),
    ]);
}

it('denies access for user without permission', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dailyreport.admin.index'))
        ->assertForbidden();
});

it('allows access for user with permission', function () {
    $user = adminUserWithReportPermission();

    $this->actingAs($user)
        ->get(route('dailyreport.admin.index'))
        ->assertOk()
        ->assertViewIs('dailyreport::admin.index');
});

it('shows a new-report badge to authorized users until they open the report page', function () {
    $employee = EmployeeFactory::new()->create(['name' => 'Pegawai Laporan']);
    makeReportFor($employee, now()->toDateString(), 'Laporan Baru');
    $user = adminUserWithReportPermission();

    $this->actingAs($user)
        ->get(route('dashboard.index'))
        ->assertOk()
        ->assertSee('aria-label="Laporan pegawai baru"', false);

    $this->get(route('dailyreport.admin.index'))->assertOk();

    $this->get(route('dashboard.index'))
        ->assertOk()
        ->assertDontSee('aria-label="Laporan pegawai baru"', false);
});

it('shows only todays reports on initial view', function () {
    $user = adminUserWithReportPermission();
    $department = DepartmentFactory::new()->create();

    $todayEmp = makeEmployeeInDepartment('Hari Ini', $department);
    $pastEmp = makeEmployeeInDepartment('Kemarin', $department);

    $todayReport = makeReportFor($todayEmp, now()->toDateString(), 'Laporan Hari Ini');
    makeReportFor($pastEmp, now()->subDay()->toDateString(), 'Laporan Kemarin');

    $this->actingAs($user)
        ->get(route('dailyreport.admin.index'))
        ->assertOk()
        ->assertViewHas('reports', function ($reports) use ($todayReport) {
            $ids = $reports->pluck('id')->all();

            return $ids === [$todayReport->id];
        });
});

it('filters by specific date', function () {
    $user = adminUserWithReportPermission();
    $department = DepartmentFactory::new()->create();
    $emp = makeEmployeeInDepartment(' Pegawai Tanggal', $department);

    $report = makeReportFor($emp, '2026-11-10', 'Tanggal 10');
    makeReportFor($emp, '2026-11-11', 'Tanggal 11');

    $this->actingAs($user)
        ->get(route('dailyreport.admin.index', ['mode' => 'date', 'date' => '2026-11-10']))
        ->assertOk()
        ->assertViewHas('reports', fn ($reports) => $reports->pluck('id')->all() === [$report->id]);
});

it('filters by month', function () {
    $user = adminUserWithReportPermission();
    $department = DepartmentFactory::new()->create();
    $emp = makeEmployeeInDepartment('Pegawai Bulan', $department);

    $inMonth = makeReportFor($emp, '2026-11-10', 'Nov');
    makeReportFor($emp, '2026-12-10', 'Des');

    $this->actingAs($user)
        ->get(route('dailyreport.admin.index', ['mode' => 'month', 'month' => 11, 'year' => 2026]))
        ->assertOk()
        ->assertViewHas('reports', fn ($reports) => $reports->pluck('id')->all() === [$inMonth->id]);
});

it('filters by department', function () {
    $user = adminUserWithReportPermission();
    $deptA = DepartmentFactory::new()->create(['name' => 'Divisi A']);
    $deptB = DepartmentFactory::new()->create(['name' => 'Divisi B']);

    $empA = makeEmployeeInDepartment('Pegawai A', $deptA);
    $empB = makeEmployeeInDepartment('Pegawai B', $deptB);

    $reportA = makeReportFor($empA, now()->toDateString(), 'A');
    makeReportFor($empB, now()->toDateString(), 'B');

    $this->actingAs($user)
        ->get(route('dailyreport.admin.index', ['department_id' => $deptA->id]))
        ->assertOk()
        ->assertViewHas('reports', fn ($reports) => $reports->pluck('id')->all() === [$reportA->id]);
});

it('filters by department and date combined', function () {
    $user = adminUserWithReportPermission();
    $deptA = DepartmentFactory::new()->create();
    $deptB = DepartmentFactory::new()->create();

    $empA = makeEmployeeInDepartment('A', $deptA);
    $empB = makeEmployeeInDepartment('B', $deptB);

    $report = makeReportFor($empA, '2026-11-10', 'A-10');
    makeReportFor($empA, '2026-11-11', 'A-11');
    makeReportFor($empB, '2026-11-10', 'B-10');

    $this->actingAs($user)
        ->get(route('dailyreport.admin.index', ['mode' => 'date', 'date' => '2026-11-10', 'department_id' => $deptA->id]))
        ->assertOk()
        ->assertViewHas('reports', fn ($reports) => $reports->pluck('id')->all() === [$report->id]);
});

it('filters by department and month combined', function () {
    $user = adminUserWithReportPermission();
    $deptA = DepartmentFactory::new()->create();

    $empA = makeEmployeeInDepartment('A', $deptA);
    $report = makeReportFor($empA, '2026-11-10', 'A-Nov');
    makeReportFor($empA, '2026-12-10', 'A-Des');

    $this->actingAs($user)
        ->get(route('dailyreport.admin.index', ['mode' => 'month', 'month' => 11, 'year' => 2026, 'department_id' => $deptA->id]))
        ->assertOk()
        ->assertViewHas('reports', fn ($reports) => $reports->pluck('id')->all() === [$report->id]);
});

it('searches across all dates ignoring period filter', function () {
    $user = adminUserWithReportPermission();
    $department = DepartmentFactory::new()->create();
    $emp = makeEmployeeInDepartment('Cari Pegawai', $department);

    $old = makeReportFor($emp, '2026-01-05', 'Judul Unik Cari');
    makeReportFor($emp, now()->toDateString(), 'Lain');

    $this->actingAs($user)
        ->get(route('dailyreport.admin.index', ['mode' => 'today', 'q' => 'Judul Unik']))
        ->assertOk()
        ->assertViewHas('reports', fn ($reports) => $reports->pluck('id')->contains($old->id));
});

it('search matches item content and employee name', function () {
    $user = adminUserWithReportPermission();
    $department = DepartmentFactory::new()->create();
    $emp = makeEmployeeInDepartment('Nama Spesifik Orang', $department);

    $report = makeReportFor($emp, '2026-02-02', 'Biasa');
    $report->items()->create(['type' => 'activity', 'sort_order' => 1, 'content' => 'KataKunciItem Rahasia']);

    $this->actingAs($user)
        ->get(route('dailyreport.admin.index', ['q' => 'KataKunciItem']))
        ->assertOk()
        ->assertViewHas('reports', fn ($reports) => $reports->pluck('id')->contains($report->id));

    $this->actingAs($user)
        ->get(route('dailyreport.admin.index', ['q' => 'Nama Spesifik']))
        ->assertOk()
        ->assertViewHas('reports', fn ($reports) => $reports->pluck('id')->contains($report->id));
});

it('lists employees without report correctly', function () {
    $user = adminUserWithReportPermission();
    $deptA = DepartmentFactory::new()->create();
    $deptB = DepartmentFactory::new()->create();
    $shift = ShiftFactory::new()->create();

    $empKerjaTanpa = makeEmployeeInDepartment('Kerja Tanpa Laporan', $deptA);
    $empKerjaSudah = makeEmployeeInDepartment('Kerja Sudah Laporan', $deptA);
    $empLibur = makeEmployeeInDepartment('Libur', $deptA);
    $empB = makeEmployeeInDepartment('Divisi B', $deptB);

    Schedule::create(['employee_id' => $empKerjaTanpa->id, 'date' => now()->toDateString(), 'type' => 'kerja', 'shift_id' => $shift->id]);
    $sudahSchedule = Schedule::create(['employee_id' => $empKerjaSudah->id, 'date' => now()->toDateString(), 'type' => 'kerja', 'shift_id' => $shift->id]);
    DailyReport::create(['schedule_id' => $sudahSchedule->id, 'title' => 'Sudah', 'submitted_at' => now()]);
    Schedule::create(['employee_id' => $empLibur->id, 'date' => now()->toDateString(), 'type' => 'libur', 'shift_id' => null]);
    Schedule::create(['employee_id' => $empB->id, 'date' => now()->toDateString(), 'type' => 'kerja', 'shift_id' => $shift->id]);

    $this->actingAs($user)
        ->get(route('dailyreport.admin.index', ['tab' => 'belum', 'department_id' => $deptA->id]))
        ->assertOk()
        ->assertViewHas('employeesWithoutReport', function ($schedules) use ($empKerjaTanpa) {
            $ids = $schedules->pluck('employee_id')->all();

            return $ids === [$empKerjaTanpa->id];
        });
});

it('shows detail of a report', function () {
    $user = adminUserWithReportPermission();
    $department = DepartmentFactory::new()->create();
    $position = PositionFactory::new()->create(['name' => 'Perawat']);
    $emp = makeEmployeeInDepartment('Detail Pegawai', $department, $position);

    $report = makeReportFor($emp, '2026-11-10', 'Judul Detail');
    $report->items()->createMany([
        ['type' => 'activity', 'sort_order' => 1, 'content' => 'Kegiatan Detail'],
        ['type' => 'plan', 'sort_order' => 1, 'content' => 'Rencana Detail'],
    ]);

    $this->actingAs($user)
        ->get(route('dailyreport.admin.show', $report->id))
        ->assertOk()
        ->assertViewIs('dailyreport::admin.show')
        ->assertSee('Judul Detail')
        ->assertSee('Kegiatan Detail')
        ->assertSee('Rencana Detail');
});

it('exports pdf with correct content type and content', function () {
    $user = adminUserWithReportPermission();
    $department = DepartmentFactory::new()->create();
    $emp = makeEmployeeInDepartment('PDF Pegawai', $department);

    $report = makeReportFor($emp, now()->toDateString(), 'Judul PDF');
    $report->items()->create(['type' => 'activity', 'sort_order' => 1, 'content' => 'Isi PDF Kegiatan']);

    $response = $this->actingAs($user)
        ->get(route('dailyreport.admin.export-pdf'));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');
    expect(strlen($response->getContent()))->toBeGreaterThan(1000);
});

it('export respects the 500 report limit', function () {
    $user = adminUserWithReportPermission();
    $department = DepartmentFactory::new()->create();
    $emp = makeEmployeeInDepartment('Banyak', $department);

    for ($i = 1; $i <= 3; $i++) {
        $schedule = Schedule::create([
            'employee_id' => $emp->id,
            'date' => now()->subDays($i)->toDateString(),
            'type' => 'kerja',
            'shift_id' => ShiftFactory::new()->create()->id,
        ]);
        DailyReport::create(['schedule_id' => $schedule->id, 'title' => 'L', 'submitted_at' => now()]);
    }

    $service = app(DailyReportServiceInterface::class);
    $data = $service->adminExportData(['mode' => 'month', 'month' => (int) now()->format('n'), 'year' => (int) now()->format('Y')], 2);

    expect($data['truncated'])->toBeTrue()
        ->and($data['reports']->count())->toBe(2);
});
