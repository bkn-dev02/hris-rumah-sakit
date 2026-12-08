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

        // Admin cuma dapat izin "view" untuk sementara
        $admin = Role::where('code', 'admin')->first();
        $viewPermissionIds = Permission::where('code', 'like', '%.view')->pluck('id');
        $admin?->permissions()->sync($viewPermissionIds);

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
    }
}
