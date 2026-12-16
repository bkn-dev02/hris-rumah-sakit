<?php

namespace Modules\Security\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Security\Models\Permission;
use Modules\Security\Models\Role;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Super Admin dapat semua permission
        $superAdmin = Role::where('code', 'super-admin')->first();
        $superAdmin?->permissions()->sync(Permission::pluck('id'));

        // Admin mendapat izin melihat data dan menambah user.
        $admin = Role::where('code', 'admin')->first();
        $adminPermissionIds = Permission::where('code', 'like', '%.view')
            ->orWhere('code', 'users.create')
            ->pluck('id');
        $admin?->permissions()->sync($adminPermissionIds);

        $userManagementPermissionIds = Permission::whereIn('code', ['users.view', 'users.create'])
            ->pluck('id');
        Role::where('code', 'hrd')->first()?->permissions()
            ->syncWithoutDetaching($userManagementPermissionIds);

        $overtimeView = Permission::where('code', 'overtime.view')->value('id');
        $overtimeApprove = Permission::where('code', 'overtime.approve')->value('id');

        Role::whereIn('code', ['admin', 'hrd'])->get()->each(
            fn (Role $role) => $role->permissions()->syncWithoutDetaching(
                array_filter([$overtimeView, $overtimeApprove])
            )
        );

        $salaryView = Permission::where('code', 'salary.view')->value('id');
        $salaryManage = Permission::where('code', 'salary.manage')->value('id');
        $salaryPublish = Permission::where('code', 'salary.publish')->value('id');

        Role::whereIn('code', ['admin', 'hrd'])->get()->each(
            fn (Role $role) => $role->permissions()->syncWithoutDetaching(
                array_filter([$salaryView, $salaryManage, $salaryPublish])
            )
        );

        Role::where('code', 'direktur')->first()?->permissions()->syncWithoutDetaching(
            array_filter([$overtimeView, $salaryView])
        );

        $activityLogsView = Permission::where('code', 'activity-logs.view')->value('id');

        Role::whereIn('code', ['hrd', 'pegawai'])->get()->each(
            fn (Role $role) => $role->permissions()->syncWithoutDetaching(
                array_filter([$activityLogsView])
            )
        );
    }
}
