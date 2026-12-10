<?php

use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Models\LeaveType;
use Modules\Master\Database\Factories\EmployeeFactory;
use Modules\Security\Models\Role;
use Modules\Security\Models\User;

function createDashboardActivityHistory(): void
{
    $employees = EmployeeFactory::new()->count(5)->create();
    $leaveType = LeaveType::query()->create([
        'code' => 'TEST-LEAVE',
        'name' => 'Test Leave',
        'is_active' => true,
        'requires_quota' => false,
    ]);

    foreach ($employees->take(3) as $employee) {
        LeaveRequest::query()->create([
            'employee_id' => $employee->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->toDateString(),
            'total_days' => 1,
            'reason' => 'Test activity',
            'status' => 'approved',
        ]);
    }
}

function createDashboardRoleUser(string $code): User
{
    $user = User::factory()->create();
    $role = Role::query()->create([
        'name' => ucfirst($code),
        'code' => $code,
        'is_active' => true,
    ]);
    $user->roles()->attach($role);

    return $user;
}

test('admin dashboard limits recent activities to six', function () {
    createDashboardActivityHistory();
    $user = createDashboardRoleUser('admin');

    $response = $this->actingAs($user)->get(route('dashboard.index'));

    $response->assertOk();
    expect($response->viewData('sections')['hrd']['recentActivities'])->toHaveCount(6);
});

test('other elevated roles keep their existing activity limit', function () {
    createDashboardActivityHistory();
    $user = createDashboardRoleUser('hrd');

    $response = $this->actingAs($user)->get(route('dashboard.index'));

    $response->assertOk();
    expect($response->viewData('sections')['hrd']['recentActivities'])->toHaveCount(8);
});
