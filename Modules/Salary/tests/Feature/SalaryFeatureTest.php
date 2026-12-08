<?php

use Carbon\Carbon;
use Laravel\Sanctum\Sanctum;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Master\Database\Factories\DepartmentFactory;
use Modules\Master\Database\Factories\EmployeeFactory;
use Modules\Master\Database\Factories\EmployeePlacementFactory;
use Modules\Master\Models\Employee;
use Modules\Overtime\Models\OvertimeRequest;
use Modules\Salary\Contracts\Services\SalaryServiceInterface;
use Modules\Salary\Exports\SalaryExport;
use Modules\Salary\Models\SalaryAllowanceType;
use Modules\Salary\Models\SalaryDeductionType;
use Modules\Salary\Models\SalaryHistory;
use Modules\Security\Database\Seeders\PermissionSeeder;
use Modules\Security\Database\Seeders\RolePermissionSeeder;
use Modules\Security\Database\Seeders\RoleSeeder;
use Modules\Security\Models\Permission;
use Modules\Security\Models\Role;
use Modules\Security\Models\User;

afterEach(function () {
    Carbon::setTestNow();
});

function makeSalaryEmployee(): array
{
    $employee = EmployeeFactory::new()->create();

    return [$employee->user, $employee];
}

function makeSalaryAdmin(): User
{
    $permissions = collect([
        ['code' => 'salary.view', 'name' => 'Lihat Manajemen Gaji'],
        ['code' => 'salary.manage', 'name' => 'Kelola Komponen Gaji'],
        ['code' => 'salary.publish', 'name' => 'Terbitkan Slip Gaji'],
    ])->map(fn (array $permission) => Permission::firstOrCreate(
        ['code' => $permission['code']],
        ['module' => 'Salary', 'name' => $permission['name'], 'is_active' => true]
    ));

    $role = Role::firstOrCreate(
        ['code' => 'admin'],
        ['name' => 'Admin', 'is_active' => true]
    );
    $role->permissions()->syncWithoutDetaching($permissions->pluck('id'));

    [$user] = makeSalaryEmployee();
    $user->roles()->attach($role->id);

    return $user;
}

function makeSalaryOvertime(Employee $employee, string $date, string $status, ?string $amount): OvertimeRequest
{
    return OvertimeRequest::query()->create([
        'employee_id' => $employee->id,
        'overtime_date' => $date,
        'start_time' => '18:00',
        'end_time' => '20:00',
        'duration_minutes' => 120,
        'reason' => 'Penyelesaian pekerjaan',
        'period_month' => Carbon::parse($date)->format('Y-m'),
        'status' => $status,
        'approved_amount' => $amount,
        'expires_at' => Carbon::parse($date)->endOfMonth()->addDays(5),
        'processed_at' => $status === 'approved' ? now() : null,
    ]);
}

it('keeps salary changes as history and makes changes effective next month', function () {
    Carbon::setTestNow('2026-12-07 12:00:00');
    [, $employee] = makeSalaryEmployee();
    $service = app(SalaryServiceInterface::class);

    $service->recordSalaryChange($employee->id, 5000000, null, 'Konfigurasi awal');
    $service->recordSalaryChange($employee->id, 6000000, null, 'Penyesuaian gaji');

    $history = SalaryHistory::query()
        ->where('employee_id', $employee->id)
        ->orderBy('id')
        ->get();

    expect($history)->toHaveCount(2)
        ->and($history[0]->amount)->toBe('5000000.00')
        ->and($history[0]->effective_from->format('Y-m-d'))->toBe('2026-12-01')
        ->and($history[1]->amount)->toBe('6000000.00')
        ->and($history[1]->effective_from->format('Y-m-d'))->toBe('2027-01-01');

    expect(fn () => $history[0]->update(['amount' => 1000000]))
        ->toThrow(LogicException::class);
});

it('builds itemized slips from multiple allowances, approved overtime and multiple noted deductions', function () {
    Carbon::setTestNow('2026-12-07 12:00:00');
    [$user, $employee] = makeSalaryEmployee();
    $service = app(SalaryServiceInterface::class);
    $service->recordSalaryChange($employee->id, 5000000, null, null);

    $transport = SalaryAllowanceType::query()->create(['code' => 'transport', 'name' => 'Transportasi', 'is_active' => true]);
    $meal = SalaryAllowanceType::query()->create(['code' => 'meal', 'name' => 'Makan', 'is_active' => true]);
    $lateness = SalaryDeductionType::query()->create(['code' => 'lateness', 'name' => 'Keterlambatan', 'is_active' => true]);
    $other = SalaryDeductionType::query()->create(['code' => 'other', 'name' => 'Potongan lainnya', 'is_active' => true]);

    $service->recordAllowanceChange($employee->id, $transport->id, 'set', 300000, null, null);
    $service->recordAllowanceChange($employee->id, $transport->id, 'set', 400000, null, 'Perubahan nominal');
    $service->recordAllowanceChange($employee->id, $meal->id, 'set', 200000, null, null);

    makeSalaryOvertime($employee, '2026-12-03', 'approved', '350000.00');
    makeSalaryOvertime($employee, '2026-12-04', 'pending', null);
    makeSalaryOvertime($employee, '2026-12-05', 'rejected', null);

    $slip = $service->createOrRefreshDraft($employee->id, '2026-12', null);
    $slip = $service->addDeduction($slip->id, $lateness->id, 50000, 'Terlambat masuk');
    $slip = $service->addDeduction($slip->id, $other->id, 100000, 'Koreksi inventaris');
    $slip = $service->publish($slip->id, null);

    expect($slip->status)->toBe('published')
        ->and((float) $slip->base_salary)->toBe(5000000.0)
        ->and((float) $slip->total_allowances)->toBe(500000.0)
        ->and((float) $slip->total_overtime)->toBe(350000.0)
        ->and((float) $slip->total_deductions)->toBe(150000.0)
        ->and($slip->items->where('item_type', 'allowance'))->toHaveCount(2)
        ->and($slip->items->where('item_type', 'overtime'))->toHaveCount(1)
        ->and($slip->items->where('item_type', 'deduction'))->toHaveCount(2)
        ->and($slip->total)->toBe(5700000.0);

    Sanctum::actingAs($user);

    $periodResponse = $this->getJson('/api/v1/salaries?year=2026&month=12')
        ->assertOk()
        ->assertJsonPath('data.total', 5700000)
        ->assertJsonCount(2, 'data.allowances')
        ->assertJsonCount(1, 'data.overtime_claims')
        ->assertJsonCount(2, 'data.deductions')
        ->assertJsonPath('data.deductions.0.note', 'Terlambat masuk');

    $this->getJson('/api/v1/salaries/'.$slip->id)
        ->assertOk()
        ->assertExactJson($periodResponse->json());
});

it('only exposes published salary slips to their owning employee', function () {
    Carbon::setTestNow('2026-12-07 12:00:00');
    [$user, $employee] = makeSalaryEmployee();
    [$otherUser, $otherEmployee] = makeSalaryEmployee();
    $service = app(SalaryServiceInterface::class);
    $service->recordSalaryChange($employee->id, 4000000, null, null);
    $service->recordSalaryChange($otherEmployee->id, 7000000, null, null);
    $draft = $service->createOrRefreshDraft($employee->id, '2026-12', null);

    Sanctum::actingAs($user);
    $this->getJson('/api/v1/salaries?year=2026&month=12')
        ->assertNotFound()
        ->assertJsonPath('success', false);

    $service->publish($draft->id, null);
    Sanctum::actingAs($otherUser);
    $this->getJson('/api/v1/salaries?year=2026&month=12')
        ->assertNotFound()
        ->assertJsonPath('success', false);

    Sanctum::actingAs($user);
    $this->getJson('/api/v1/salaries?year=2026&month=12')
        ->assertOk()
        ->assertJsonPath('data.base_salary', 4000000);
});

it('hides another employee, draft and nonexistent salary slips behind the same 404 response', function () {
    Carbon::setTestNow('2026-12-07 12:00:00');
    [$user, $employee] = makeSalaryEmployee();
    [, $otherEmployee] = makeSalaryEmployee();
    $service = app(SalaryServiceInterface::class);
    $service->recordSalaryChange($employee->id, 4000000, null, null);
    $service->recordSalaryChange($otherEmployee->id, 7000000, null, null);

    $ownDraft = $service->createOrRefreshDraft($employee->id, '2026-12', null);
    $otherSlip = $service->createOrRefreshDraft($otherEmployee->id, '2026-12', null);
    $otherSlip = $service->publish($otherSlip->id, null);

    Sanctum::actingAs($user);
    $notFoundResponse = [
        'success' => false,
        'message' => 'Rincian gaji tidak ditemukan.',
    ];

    $this->getJson('/api/v1/salaries/'.$otherSlip->id)
        ->assertNotFound()
        ->assertExactJson($notFoundResponse);
    $this->getJson('/api/v1/salaries/'.$ownDraft->id)
        ->assertNotFound()
        ->assertExactJson($notFoundResponse);
    $this->getJson('/api/v1/salaries/999999999')
        ->assertNotFound()
        ->assertExactJson($notFoundResponse);
});

it('lists only the authenticated employee published slips in newest-period order', function () {
    Carbon::setTestNow('2026-10-07 12:00:00');
    [$user, $employee] = makeSalaryEmployee();
    [, $otherEmployee] = makeSalaryEmployee();
    $service = app(SalaryServiceInterface::class);
    $service->recordSalaryChange($employee->id, 4000000, null, null);
    $service->recordSalaryChange($otherEmployee->id, 7000000, null, null);

    $october = $service->createOrRefreshDraft($employee->id, '2026-10', null);
    $october = $service->publish($october->id, null);
    $service->createOrRefreshDraft($employee->id, '2026-11', null);
    $december = $service->createOrRefreshDraft($employee->id, '2026-12', null);
    $december = $service->publish($december->id, null);
    $otherSlip = $service->createOrRefreshDraft($otherEmployee->id, '2026-12', null);
    $service->publish($otherSlip->id, null);

    Sanctum::actingAs($user);
    $response = $this->getJson('/api/v1/salaries')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Daftar slip gaji.')
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $december->id)
        ->assertJsonPath('data.0.period', '2026-12')
        ->assertJsonPath('data.0.total', 4000000)
        ->assertJsonPath('data.1.id', $october->id)
        ->assertJsonPath('data.1.period', '2026-10');

    expect(array_column($response->json('data'), 'id'))
        ->toBe([$december->id, $october->id]);
});

it('returns an empty published slip list when the employee has no published slips', function () {
    [$user] = makeSalaryEmployee();
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/salaries')
        ->assertOk()
        ->assertExactJson([
            'success' => true,
            'message' => 'Daftar slip gaji.',
            'data' => [],
        ]);
});

it('requires authentication and validates requested salary periods', function () {
    $this->getJson('/api/v1/salaries')
        ->assertUnauthorized()
        ->assertJsonPath('success', false);
    $this->getJson('/api/v1/salaries/123')
        ->assertUnauthorized()
        ->assertJsonPath('success', false);

    [$user] = makeSalaryEmployee();
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/salaries?year=2026&month=13')
        ->assertUnprocessable()
        ->assertJsonPath('success', false);
});

it('renders salary management screens for users with salary permissions', function () {
    Carbon::setTestNow('2026-12-07 12:00:00');
    $user = makeSalaryAdmin();
    [, $employee] = makeSalaryEmployee();
    $this->actingAs($user);

    $this->get('/admin/salaries?period=2026-12')
        ->assertOk()
        ->assertViewIs('salary::admin.index');
    $this->get('/admin/salaries/types')
        ->assertOk()
        ->assertViewIs('salary::admin.types');
    $this->get('/admin/salaries/employees/'.$employee->id)
        ->assertOk()
        ->assertViewIs('salary::admin.employee');
});

it('filters salary employees by active department and preserves filter context', function () {
    Carbon::setTestNow('2026-12-07 12:00:00');
    $user = makeSalaryAdmin();
    $department = DepartmentFactory::new()->create(['name' => 'Rawat Inap']);
    $otherDepartment = DepartmentFactory::new()->create(['name' => 'Farmasi']);
    [, $employeeInDepartment] = makeSalaryEmployee();
    [, $employeeInOtherDepartment] = makeSalaryEmployee();
    [, $employeeWithoutPlacement] = makeSalaryEmployee();
    [, $employeeWithEndedPlacement] = makeSalaryEmployee();

    EmployeePlacementFactory::new()->create([
        'employee_id' => $employeeInDepartment->id,
        'department_id' => $department->id,
    ]);
    EmployeePlacementFactory::new()->create([
        'employee_id' => $employeeInOtherDepartment->id,
        'department_id' => $otherDepartment->id,
    ]);
    EmployeePlacementFactory::new()->create([
        'employee_id' => $employeeWithEndedPlacement->id,
        'department_id' => $department->id,
        'end_date' => '2026-11-30',
    ]);

    $this->actingAs($user)
        ->get('/admin/salaries?period=2026-12&department_id='.$department->id)
        ->assertOk()
        ->assertViewHas('departmentId', $department->id)
        ->assertViewHas('employees', fn ($employees) => $employees->pluck('id')->all() === [$employeeInDepartment->id]);
});

it('shows salary component totals in the salary list', function () {
    Carbon::setTestNow('2026-12-07 12:00:00');
    $user = makeSalaryAdmin();
    [, $employee] = makeSalaryEmployee();
    $service = app(SalaryServiceInterface::class);
    $service->recordSalaryChange($employee->id, 5000000, null, null);
    $allowance = SalaryAllowanceType::query()->create([
        'code' => 'transport-list',
        'name' => 'Transportasi',
        'is_active' => true,
    ]);
    $service->recordAllowanceChange($employee->id, $allowance->id, 'set', 300000, null, null);
    makeSalaryOvertime($employee, '2026-12-03', 'approved', '350000.00');
    $deduction = SalaryDeductionType::query()->create([
        'code' => 'deduction-list',
        'name' => 'Potongan',
        'is_active' => true,
    ]);
    $slip = $service->createOrRefreshDraft($employee->id, '2026-12', null);
    $service->addDeduction($slip->id, $deduction->id, 100000, 'Catatan potongan');
    $service->publish($slip->id, null);

    $this->actingAs($user)
        ->get('/admin/salaries?period=2026-12')
        ->assertOk()
        ->assertSee('Gaji Pokok')
        ->assertSee('Tunjangan')
        ->assertSee('Lembur')
        ->assertSee('Potongan')
        ->assertSee('Total Diterima')
        ->assertSee('Rp 5.000.000,00')
        ->assertSee('Rp 300.000,00')
        ->assertSee('Rp 350.000,00')
        ->assertSee('Rp 100.000,00')
        ->assertSee('Rp 5.550.000,00')
        ->assertDontSee('overflow-x-auto')
        ->assertSee('xl:grid')
        ->assertSee('flex-col items-start');
});

it('exports filtered salary rows with one column per master allowance and deduction type', function () {
    Carbon::setTestNow('2026-12-07 12:00:00');
    $user = makeSalaryAdmin();
    $department = DepartmentFactory::new()->create(['name' => 'Rawat Inap']);
    $otherDepartment = DepartmentFactory::new()->create(['name' => 'Farmasi']);
    [, $employee] = makeSalaryEmployee();
    [, $employeeWithoutSlip] = makeSalaryEmployee();
    [, $employeeOutsideDepartment] = makeSalaryEmployee();

    foreach ([$employee, $employeeWithoutSlip] as $departmentEmployee) {
        EmployeePlacementFactory::new()->create([
            'employee_id' => $departmentEmployee->id,
            'department_id' => $department->id,
        ]);
    }
    EmployeePlacementFactory::new()->create([
        'employee_id' => $employeeOutsideDepartment->id,
        'department_id' => $otherDepartment->id,
    ]);

    $service = app(SalaryServiceInterface::class);
    $service->recordSalaryChange($employee->id, 5000000, null, null);
    $transport = SalaryAllowanceType::query()->create([
        'code' => 'transport-export',
        'name' => 'Transportasi',
        'is_active' => true,
    ]);
    $meal = SalaryAllowanceType::query()->create([
        'code' => 'meal-export',
        'name' => 'Makan',
        'is_active' => true,
    ]);
    SalaryAllowanceType::query()->create([
        'code' => 'inactive-export',
        'name' => 'Tunjangan Lama',
        'is_active' => false,
    ]);
    $service->recordAllowanceChange($employee->id, $transport->id, 'set', 100000, null, null);
    $service->recordAllowanceChange($employee->id, $meal->id, 'set', 200000, null, null);
    makeSalaryOvertime($employee, '2026-12-03', 'approved', '300000.00');

    $travelDeduction = SalaryDeductionType::query()->create([
        'code' => 'travel-export',
        'name' => 'Potongan perjalanan',
        'is_active' => true,
    ]);
    $otherDeduction = SalaryDeductionType::query()->create([
        'code' => 'other-export',
        'name' => 'Potongan lainnya',
        'is_active' => true,
    ]);
    $slip = $service->createOrRefreshDraft($employee->id, '2026-12', null);
    $service->addDeduction($slip->id, $travelDeduction->id, 50000, 'Koreksi perjalanan');
    $service->addDeduction($slip->id, $otherDeduction->id, 25000, 'Potongan lain');
    $service->publish($slip->id, null);

    $listing = $service->employeesForPeriod('2026-12', $department->id);
    $xlsx = Excel::raw(new SalaryExport(
        $listing['employees'],
        $listing['slips'],
        $service->allowanceTypes(),
        $service->deductionTypes()
    ), Maatwebsite\Excel\Excel::XLSX);
    expect(substr($xlsx, 0, 2))->toBe('PK');

    Excel::fake();
    $this->actingAs($user)
        ->get('/admin/salaries/export?period=2026-12&department_id='.$department->id)
        ->assertOk();

    Excel::assertDownloaded(
        'laporan-gaji-2026-12-divisi-'.$department->id.'.xlsx',
        function (SalaryExport $export) use ($employee, $employeeWithoutSlip, $employeeOutsideDepartment) {
            $headings = $export->headings();
            $rows = collect($export->array())->keyBy(0);

            expect($headings)->toBe([
                'Nama Pegawai',
                'Jabatan',
                'Divisi',
                'Gaji Pokok',
                'Tunjangan - Makan (meal-export)',
                'Tunjangan - Transportasi (transport-export)',
                'Tunjangan - Tunjangan Lama (inactive-export)',
                'Lembur',
                'Potongan - Potongan lainnya (other-export)',
                'Potongan - Potongan perjalanan (travel-export)',
                'Total',
                'Status Slip',
            ])->and($rows)->toHaveCount(2)
                ->and($rows->get($employee->name)[3])->toBe(5000000.0)
                ->and($rows->get($employee->name)[2])->toBe('Rawat Inap')
                ->and($rows->get($employee->name)[4])->toBe(200000.0)
                ->and($rows->get($employee->name)[5])->toBe(100000.0)
                ->and($rows->get($employee->name)[6])->toBe(0.0)
                ->and($rows->get($employee->name)[7])->toBe(300000.0)
                ->and($rows->get($employee->name)[8])->toBe(25000.0)
                ->and($rows->get($employee->name)[9])->toBe(50000.0)
                ->and($rows->get($employee->name)[10])->toBe(5525000.0)
                ->and($rows->get($employee->name)[11])->toBe('Diterbitkan')
                ->and($rows->get($employeeWithoutSlip->name)[3])->toBeNull()
                ->and($rows->get($employeeWithoutSlip->name)[11])->toBe('Belum disiapkan')
                ->and($rows->has($employeeOutsideDepartment->name))->toBeFalse();

            return true;
        }
    );
});

it('denies access to salary management without the view permission', function () {
    [$user] = makeSalaryEmployee();
    $this->actingAs($user)
        ->get('/admin/salaries')
        ->assertForbidden();
});

it('seeds salary view permission for the admin role like overtime', function () {
    $this->seed(PermissionSeeder::class);
    $this->seed(RoleSeeder::class);
    $this->seed(RolePermissionSeeder::class);

    $adminRole = Role::query()->where('code', 'admin')->firstOrFail();

    expect($adminRole->permissions()->where('code', 'salary.view')->exists())->toBeTrue()
        ->and($adminRole->permissions()->where('code', 'salary.manage')->exists())->toBeTrue()
        ->and($adminRole->permissions()->where('code', 'salary.publish')->exists())->toBeTrue();
});

it('records post-publication corrections separately without changing original slip components', function () {
    Carbon::setTestNow('2026-12-07 12:00:00');
    [, $employee] = makeSalaryEmployee();
    $service = app(SalaryServiceInterface::class);
    $service->recordSalaryChange($employee->id, 5000000, null, null);
    $slip = $service->createOrRefreshDraft($employee->id, '2026-12', null);
    $published = $service->publish($slip->id, null);

    $corrected = $service->addAdjustment($published->id, -25000.50, 'Koreksi administrasi', null);

    expect($corrected->fresh()->base_salary)->toBe('5000000.00')
        ->and($corrected->adjustments)->toHaveCount(1)
        ->and($corrected->total)->toBe(4974999.5);
});
