<?php

use Modules\Attendance\Models\CheckIn;
use Modules\Master\Database\Factories\DepartmentFactory;
use Modules\Master\Database\Factories\EmployeeFactory;
use Modules\Master\Database\Factories\EmployeePlacementFactory;
use Modules\Master\Models\Employee;
use Modules\Security\Models\Permission;
use Modules\Security\Models\Role;

function makeEmergencyApprovalUser(string $roleCode = 'admin'): array
{
    $permission = Permission::firstOrCreate(
        ['code' => 'emergency-attendance.approve'],
        ['module' => 'Attendance', 'name' => 'Approve Presensi Darurat', 'is_active' => true]
    );
    $role = Role::firstOrCreate(
        ['code' => $roleCode],
        ['name' => ucfirst($roleCode), 'is_active' => true]
    );
    $role->permissions()->syncWithoutDetaching([$permission->id]);

    $employee = EmployeeFactory::new()->create();
    $user = $employee->user;
    $user->roles()->syncWithoutDetaching([$role->id]);

    return [$user, $employee];
}

function makeEmergencyCheckIn(Employee $employee, array $attributes = []): CheckIn
{
    return CheckIn::query()->create(array_merge([
        'employee_id' => $employee->id,
        'type' => 'emergency',
        'checked_at' => now(),
        'latitude' => '-6.2000000',
        'longitude' => '106.8166667',
        'photo' => 'attendance/emergency/selfie.jpg',
        'emergency_photo' => 'attendance/emergency/proof.jpg',
        'emergency_reason' => 'Kendaraan mogok',
        'emergency_status' => 'pending',
    ], $attributes));
}

it('provides a pending detail link, map and decision controls to an approver', function () {
    [$user] = makeEmergencyApprovalUser();
    $employee = EmployeeFactory::new()->create();
    $checkIn = makeEmergencyCheckIn($employee);

    $this->actingAs($user)
        ->get(route('attendance.emergency.index', ['tab' => 'pending']))
        ->assertOk()
        ->assertSee('Lihat Detail')
        ->assertSee(route('attendance.emergency.show', $checkIn->id));

    $this->get(route('attendance.emergency.show', $checkIn->id))
        ->assertOk()
        ->assertSee('emergency-map')
        ->assertSee('Setujui Presensi')
        ->assertSee('Tolak Presensi');

    $this->post(route('attendance.emergency.decide', $checkIn->id), [
        'decision' => 'reject',
        'note' => 'Lokasi tidak sesuai bukti.',
    ])->assertRedirect(route('attendance.emergency.index'));

    expect($checkIn->fresh()->emergency_status)->toBe('rejected')
        ->and($checkIn->fresh()->emergency_decision_note)->toBe('Lokasi tidak sesuai bukti.');
});

it('limits scoped approver list, detail and decisions to their department and direct children', function () {
    [$user, $approver] = makeEmergencyApprovalUser('department-approver');
    $department = DepartmentFactory::new()->create();
    $childDepartment = DepartmentFactory::new()->create(['parent_id' => $department->id]);
    $otherDepartment = DepartmentFactory::new()->create();

    EmployeePlacementFactory::new()->create([
        'employee_id' => $approver->id,
        'department_id' => $department->id,
    ]);

    $employeeInChild = EmployeeFactory::new()->create();
    EmployeePlacementFactory::new()->create([
        'employee_id' => $employeeInChild->id,
        'department_id' => $childDepartment->id,
    ]);
    $childCheckIn = makeEmergencyCheckIn($employeeInChild);

    $employeeOutsideScope = EmployeeFactory::new()->create();
    EmployeePlacementFactory::new()->create([
        'employee_id' => $employeeOutsideScope->id,
        'department_id' => $otherDepartment->id,
    ]);
    $outsideCheckIn = makeEmergencyCheckIn($employeeOutsideScope);

    $this->actingAs($user)
        ->get(route('attendance.emergency.index', [
            'tab' => 'pending',
            'department_id' => $otherDepartment->id,
        ]))
        ->assertOk()
        ->assertViewHas('departmentId', $department->id)
        ->assertDontSee($employeeOutsideScope->name);

    $this->get(route('attendance.emergency.show', $outsideCheckIn->id))
        ->assertNotFound();
    $this->post(route('attendance.emergency.decide', $outsideCheckIn->id), [
        'decision' => 'reject',
    ])->assertNotFound();
    expect($outsideCheckIn->fresh()->emergency_status)->toBe('pending');

    $this->get(route('attendance.emergency.show', $childCheckIn->id))
        ->assertOk()
        ->assertSee('emergency-map');
    $this->post(route('attendance.emergency.decide', $childCheckIn->id), [
        'decision' => 'reject',
    ])->assertRedirect(route('attendance.emergency.index'));
    expect($childCheckIn->fresh()->emergency_status)->toBe('rejected');
});
