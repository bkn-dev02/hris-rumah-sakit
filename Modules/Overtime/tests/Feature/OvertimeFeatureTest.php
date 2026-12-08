<?php

use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Master\Database\Factories\EmployeeFactory;
use Modules\Master\Models\Employee;
use Modules\Overtime\Models\OvertimeRequest;
use Modules\Security\Models\Permission;
use Modules\Security\Models\Role;
use Modules\Security\Models\User;

function makeOvertimeEmployee(string $name = 'Pegawai Lembur'): array
{
    $employee = EmployeeFactory::new()->create(['name' => $name]);

    return [$employee->user, $employee];
}

function makeOvertimeAdmin(): User
{
    $viewPermission = Permission::firstOrCreate(
        ['code' => 'overtime.view'],
        ['module' => 'Overtime', 'name' => 'Lihat Manajemen Lembur', 'is_active' => true]
    );
    $approvePermission = Permission::firstOrCreate(
        ['code' => 'overtime.approve'],
        ['module' => 'Overtime', 'name' => 'Proses Pengajuan Lembur', 'is_active' => true]
    );

    $role = Role::firstOrCreate(
        ['code' => 'admin'],
        ['name' => 'Admin', 'is_active' => true]
    );
    $role->permissions()->syncWithoutDetaching([$viewPermission->id, $approvePermission->id]);

    $user = User::factory()->create();
    $user->roles()->attach($role->id);

    return $user;
}

function makeOvertimeRecord(Employee $employee, array $overrides = []): OvertimeRequest
{
    $date = $overrides['overtime_date'] ?? now()->toDateString();

    return OvertimeRequest::create(array_merge([
        'employee_id' => $employee->id,
        'overtime_date' => $date,
        'start_time' => '18:00',
        'end_time' => '20:00',
        'duration_minutes' => 120,
        'reason' => 'Penyelesaian pekerjaan',
        'period_month' => Carbon::parse($date)->format('Y-m'),
        'status' => 'pending',
        'expires_at' => now()->addDay(),
    ], $overrides));
}

function overtimeProof(string $name = 'bukti.jpg'): UploadedFile
{
    return UploadedFile::fake()->image($name);
}

it('creates an overtime request with proof and the required response shape', function () {
    Storage::fake('public');
    [$user, $employee] = makeOvertimeEmployee();
    Sanctum::actingAs($user);
    $date = now()->toDateString();

    $response = $this->post('/api/v1/overtime', [
        'date' => $date,
        'start_time' => '18:00',
        'end_time' => '20:15',
        'reason' => 'Menyelesaikan pelayanan pasien.',
        'attachments' => [overtimeProof()],
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonStructure([
            'success',
            'message',
            'data' => [
                'id',
                'date',
                'start_time',
                'end_time',
                'duration_minutes',
                'reason',
                'status',
                'approved_amount',
                'reject_note',
                'expires_at',
                'attachments' => [['id', 'url']],
            ],
        ]);

    $overtime = OvertimeRequest::query()->firstOrFail();
    expect($overtime->employee_id)->toBe($employee->id)
        ->and($overtime->duration_minutes)->toBe(135)
        ->and($overtime->period_month)->toBe(now()->format('Y-m'))
        ->and($overtime->expires_at->format('H:i:s'))->toBe('23:59:59')
        ->and($response->json('data.attachments.0.url'))->toStartWith('http');

    Storage::disk('public')->assertExists($overtime->attachments()->firstOrFail()->file_path);
});

it('rejects a future overtime date with a single Indonesian error message', function () {
    [$user] = makeOvertimeEmployee();
    Sanctum::actingAs($user);

    $this->post('/api/v1/overtime', [
        'date' => now()->addDay()->toDateString(),
        'start_time' => '18:00',
        'end_time' => '19:00',
        'reason' => 'Pekerjaan tambahan',
        'attachments' => [overtimeProof()],
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonStructure(['success', 'message'])
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Tanggal lembur tidak boleh di masa depan.');
});

it('rejects a duplicate request for the same employee and date', function () {
    [$user, $employee] = makeOvertimeEmployee();
    $date = now()->toDateString();
    makeOvertimeRecord($employee, ['overtime_date' => $date]);
    Sanctum::actingAs($user);

    $this->post('/api/v1/overtime', [
        'date' => $date,
        'start_time' => '18:00',
        'end_time' => '19:00',
        'reason' => 'Pekerjaan tambahan',
        'attachments' => [overtimeProof()],
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Pengajuan lembur untuk tanggal ini sudah pernah dibuat.');
});

it('rejects a request after its submission deadline', function () {
    [$user] = makeOvertimeEmployee();
    Sanctum::actingAs($user);

    $this->post('/api/v1/overtime', [
        'date' => now()->subMonths(2)->toDateString(),
        'start_time' => '18:00',
        'end_time' => '19:00',
        'reason' => 'Pekerjaan tambahan',
        'attachments' => [overtimeProof()],
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Batas pengajuan lembur untuk tanggal ini sudah lewat');
});

it('rejects approval when no positive amount is supplied', function () {
    [$user, $employee] = makeOvertimeEmployee();
    $overtime = makeOvertimeRecord($employee);
    $admin = makeOvertimeAdmin();

    $this->actingAs($admin)
        ->post(route('overtime.approve', $overtime->id), [])
        ->assertSessionHasErrors('amount');

    expect($overtime->fresh()->getRawOriginal('status'))->toBe('pending');
});

it('rejects a rejection without a note', function () {
    [, $employee] = makeOvertimeEmployee();
    $overtime = makeOvertimeRecord($employee);
    $admin = makeOvertimeAdmin();

    $this->actingAs($admin)
        ->post(route('overtime.reject', $overtime->id), [])
        ->assertSessionHasErrors('reject_note');

    expect($overtime->fresh()->getRawOriginal('status'))->toBe('pending');
});

it('approves a pending request and records the processor and amount', function () {
    [, $employee] = makeOvertimeEmployee();
    $overtime = makeOvertimeRecord($employee);
    $admin = makeOvertimeAdmin();
    $processor = EmployeeFactory::new()->create(['user_id' => $admin->id]);

    $this->actingAs($admin)
        ->post(route('overtime.approve', $overtime->id), ['amount' => '125000'])
        ->assertRedirect(route('overtime.show', $overtime->id))
        ->assertSessionHas('success', 'Pengajuan lembur berhasil disetujui.');

    $overtime->refresh();
    expect($overtime->status)->toBe('approved')
        ->and((float) $overtime->approved_amount)->toBe(125000.0)
        ->and($overtime->processed_by)->toBe($processor->id)
        ->and($overtime->processed_at)->not->toBeNull();
});

it('rejects a pending request and stores the required note', function () {
    [, $employee] = makeOvertimeEmployee();
    $overtime = makeOvertimeRecord($employee);
    $admin = makeOvertimeAdmin();

    $this->actingAs($admin)
        ->post(route('overtime.reject', $overtime->id), ['reject_note' => '  Bukti tidak mencukupi.  '])
        ->assertRedirect(route('overtime.show', $overtime->id))
        ->assertSessionHas('success', 'Pengajuan lembur berhasil ditolak.');

    $overtime->refresh();
    expect($overtime->status)->toBe('rejected')
        ->and($overtime->reject_note)->toBe('Bukti tidak mencukupi.')
        ->and($overtime->processed_at)->not->toBeNull();
});

it('shows effective expiry and refuses actions before the scheduled command runs', function () {
    [, $employee] = makeOvertimeEmployee();
    $overtime = makeOvertimeRecord($employee, ['expires_at' => now()->subMinute()]);
    $admin = makeOvertimeAdmin();

    expect($overtime->fresh()->status)->toBe('expired')
        ->and($overtime->fresh()->getRawOriginal('status'))->toBe('pending');

    $this->actingAs($admin)
        ->post(route('overtime.approve', $overtime->id), ['amount' => 100000])
        ->assertRedirect()
        ->assertSessionHas('error', 'Pengajuan lembur sudah kadaluarsa dan tidak dapat diproses.');

    expect($overtime->fresh()->getRawOriginal('status'))->toBe('pending');
});

it('renders the admin list and exports the active filters as an xlsx file', function () {
    [, $employee] = makeOvertimeEmployee();
    $overtime = makeOvertimeRecord($employee, ['reason' => 'Menangani pasien', 'status' => 'pending']);
    makeOvertimeRecord($employee, [
        'overtime_date' => now()->subDay()->toDateString(),
        'reason' => 'Klaim disetujui',
        'status' => 'approved',
    ]);
    $admin = makeOvertimeAdmin();

    $this->actingAs($admin)
        ->get(route('overtime.index', ['month' => now()->format('Y-m'), 'q' => 'pasien']))
        ->assertOk()
        ->assertViewIs('overtime::admin.index')
        ->assertSee('Manajemen Lembur')
        ->assertSee(
            'href="'.route('overtime.index').'" class="group flex items-center gap-3 rounded-lg border-l-4 px-3 py-2.5 text-sm font-medium transition-all duration-200 border-[#dfeee1] bg-[#edf5ee] text-[#1f4d3d] shadow-sm"',
            false
        )
        ->assertViewHas('counts', fn (array $counts) => $counts['all'] === 1 && $counts['pending'] === 1);

    $this->actingAs($admin)
        ->get(route('overtime.show', $overtime->id))
        ->assertOk()
        ->assertSee(
            'href="'.route('overtime.index').'" class="group flex items-center gap-3 rounded-lg border-l-4 px-3 py-2.5 text-sm font-medium transition-all duration-200 border-[#dfeee1] bg-[#edf5ee] text-[#1f4d3d] shadow-sm"',
            false
        );

    $this->actingAs($admin)
        ->get(route('overtime.export', [
            'month' => now()->format('Y-m'),
            'status' => 'pending',
            'q' => 'pasien',
        ]))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
});

it('shows a new-submission badge to authorized users until they open the overtime page', function () {
    [, $employee] = makeOvertimeEmployee();
    makeOvertimeRecord($employee);
    $admin = makeOvertimeAdmin();

    $this->actingAs($admin);

    expect($admin->hasPermission('overtime.view'))->toBeTrue();

    $this->get(route('dashboard.index'))
        ->assertOk()
        ->assertSee('aria-label="Pengajuan lembur baru"', false);

    $this->get(route('overtime.index'))->assertOk();

    $this->get(route('dashboard.index'))
        ->assertOk()
        ->assertDontSee('aria-label="Pengajuan lembur baru"', false);
});

it('denies users without overtime view permission access to the admin list', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('overtime.index'))
        ->assertForbidden();
});

it('expires pending rows through the scheduled command', function () {
    [, $employee] = makeOvertimeEmployee();
    $overtime = makeOvertimeRecord($employee, ['expires_at' => now()->subMinute()]);

    $this->artisan('overtime:expire-pending')->assertSuccessful();

    expect($overtime->fresh()->getRawOriginal('status'))->toBe('expired');
});

it('does not let an employee view another employee request', function () {
    [, $owner] = makeOvertimeEmployee('Pemilik');
    [$otherUser] = makeOvertimeEmployee('Pegawai Lain');
    $overtime = makeOvertimeRecord($owner);
    Sanctum::actingAs($otherUser);

    $this->getJson('/api/v1/overtime/'.$overtime->id)
        ->assertNotFound()
        ->assertJson([
            'success' => false,
            'message' => 'Pengajuan lembur tidak ditemukan.',
        ]);
});

it('does not register employee API update or delete routes', function () {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/overtime'));

    expect($routes->flatMap(fn ($route) => $route->methods())->all())
        ->not->toContain('PUT')
        ->not->toContain('PATCH')
        ->not->toContain('DELETE');
});

it('lists an expired request with its effective status', function () {
    [$user, $employee] = makeOvertimeEmployee();
    makeOvertimeRecord($employee, ['expires_at' => now()->subMinute()]);
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/overtime')
        ->assertOk()
        ->assertJsonPath('data.0.status', 'expired');
});
