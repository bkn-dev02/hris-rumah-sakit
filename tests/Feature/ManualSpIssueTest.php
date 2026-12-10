<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Master\Database\Factories\DepartmentFactory;
use Modules\Master\Database\Factories\EmployeeFactory;
use Modules\Master\Database\Factories\EmployeePlacementFactory;
use Modules\Master\Database\Factories\PositionFactory;
use Modules\Master\Database\Factories\ShiftFactory;
use Modules\Schedule\Models\SpCandidate;
use Modules\Schedule\Models\SpLetter;
use Modules\Security\Models\Permission;
use Modules\Security\Models\Role;

it('issues an SP manually and lists it in issued history without a shift candidate', function () {
    Storage::fake('public');

    $department = DepartmentFactory::new()->create();
    $position = PositionFactory::new()->create();
    $issuer = EmployeeFactory::new()->create();
    $employee = EmployeeFactory::new()->create();

    foreach ([$issuer, $employee] as $placedEmployee) {
        EmployeePlacementFactory::new()->create([
            'employee_id' => $placedEmployee->id,
            'department_id' => $department->id,
            'position_id' => $position->id,
        ]);
    }

    $issuePermission = Permission::firstOrCreate(
        ['code' => 'sp-letters.issue'],
        ['module' => 'Schedule', 'name' => 'Terbitkan Surat SP', 'is_active' => true]
    );
    $viewPermission = Permission::firstOrCreate(
        ['code' => 'sp-candidates.view'],
        ['module' => 'Schedule', 'name' => 'Lihat SP Candidate', 'is_active' => true]
    );
    $role = Role::firstOrCreate(
        ['code' => 'hrd'],
        ['name' => 'HRD', 'is_active' => true]
    );
    $role->permissions()->syncWithoutDetaching([$issuePermission->id, $viewPermission->id]);
    $issuer->user->roles()->syncWithoutDetaching([$role->id]);

    $this->actingAs($issuer->user)
        ->get(route('schedule.sp-candidates.manual.create'))
        ->assertOk()
        ->assertSee($employee->name);

    $this->post(route('schedule.sp-candidates.manual.store'), [
        'employee_id' => $employee->id,
        'date' => now()->toDateString(),
        'violation_description' => 'Tidak mematuhi prosedur keselamatan kerja.',
        'file' => UploadedFile::fake()->create('surat-sp.pdf', 100, 'application/pdf'),
    ])
        ->assertRedirect(route('schedule.sp-candidates.index', ['tab' => 'issued']))
        ->assertSessionHas('success');

    $candidate = SpCandidate::query()->where('employee_id', $employee->id)->firstOrFail();
    expect($candidate->source)->toBe('manual')
        ->and($candidate->shift_id)->toBeNull()
        ->and($candidate->violation_description)->toBe('Tidak mematuhi prosedur keselamatan kerja.')
        ->and($candidate->status)->toBe('resolved_issued');

    $this->get(route('schedule.sp-candidates.index', ['tab' => 'issued']))
        ->assertOk()
        ->assertSee($employee->name)
        ->assertSee('SP Manual');

    $this->get(route('schedule.sp-candidates.show', $candidate->id))
        ->assertOk()
        ->assertSee('Keterangan Pelanggaran')
        ->assertSee('Tidak mematuhi prosedur keselamatan kerja.')
        ->assertSee('SP ke-1');

    $letter = $candidate->spLetter()->firstOrFail();
    Storage::disk('public')->assertExists($letter->file_path);
    expect($letter->sp_number)->toBe(1);

    $this->post(route('schedule.sp-candidates.manual.store'), [
        'employee_id' => $employee->id,
        'date' => now()->subDay()->toDateString(),
        'violation_description' => 'Pelanggaran prosedur lainnya.',
        'file' => UploadedFile::fake()->create('surat-sp-kedua.pdf', 100, 'application/pdf'),
    ])->assertRedirect(route('schedule.sp-candidates.index', ['tab' => 'issued']));

    expect(SpLetter::query()->where('employee_id', $employee->id)->orderByDesc('sp_number')->value('sp_number'))
        ->toBe(2);

    $shift = ShiftFactory::new()->create();
    $attendanceCandidate = SpCandidate::query()->create([
        'employee_id' => $employee->id,
        'date' => now()->subDays(2)->toDateString(),
        'shift_id' => $shift->id,
        'department_id' => $department->id,
        'status' => 'candidate',
        'detected_at' => now(),
    ]);

    $this->post(route('schedule.sp-candidates.issue', $attendanceCandidate->id), [
        'file' => UploadedFile::fake()->create('surat-sp-absensi.pdf', 100, 'application/pdf'),
    ])->assertRedirect(route('schedule.sp-candidates.index'));

    expect($attendanceCandidate->fresh()->status)->toBe('resolved_issued')
        ->and(SpLetter::query()->where('employee_id', $employee->id)->orderByDesc('sp_number')->value('sp_number'))
        ->toBe(3);
});
