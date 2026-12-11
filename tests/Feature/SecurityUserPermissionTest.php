<?php

use Modules\Security\Database\Seeders\PermissionSeeder;
use Modules\Security\Database\Seeders\RolePermissionSeeder;
use Modules\Security\Database\Seeders\RoleSeeder;
use Modules\Security\Models\Role;

test('admin and HRD roles can view and add users after seeding', function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
        RolePermissionSeeder::class,
    ]);

    foreach (['admin', 'hrd'] as $roleCode) {
        $role = Role::query()->where('code', $roleCode)->firstOrFail();

        expect($role->permissions()->whereIn('code', ['users.view', 'users.create'])->pluck('code')->all())
            ->toEqualCanonicalizing(['users.view', 'users.create']);
    }
});
