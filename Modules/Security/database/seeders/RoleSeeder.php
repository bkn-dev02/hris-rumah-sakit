<?php

namespace Modules\Security\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Security\Models\Role;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            [
                'name'        => 'Super Admin',
                'code'        => 'super-admin',
                'description' => 'Akses penuh ke seluruh sistem.',
                'is_system'   => true,
            ],
            [
                'name'        => 'Admin',
                'code'        => 'admin',
                'description' => 'Administrator operasional.',
                'is_system'   => false,
            ],
            [
                'name'        => 'HRD',
                'code'        => 'hrd',
                'description' => 'Mengelola administrasi dan data kepegawaian.',
                'is_system'   => false,
            ],
            [
                'name'        => 'Direktur',
                'code'        => 'direktur',
                'description' => 'Mengakses dashboard dan persetujuan tingkat direktur.',
                'is_system'   => false,
            ],
            [
                'name'        => 'Pegawai',
                'code'        => 'pegawai',
                'description' => 'Mengakses fitur personal pegawai.',
                'is_system'   => false,
            ],
            [
                'name'        => 'Kepala Unit',
                'code'        => 'kepala_unit',
                'description' => 'Mengelola jadwal dan data dalam cakupan unit.',
                'is_system'   => false,
            ],
            [
                'name'        => 'Kepala Ruangan',
                'code'        => 'kepala_ruangan',
                'description' => 'Mengakses dashboard dalam cakupan ruangan.',
                'is_system'   => false,
            ],
            [
                'name'        => 'Supervisor',
                'code'        => 'supervisor',
                'description' => 'Menangani persetujuan sesuai kewenangan supervisor.',
                'is_system'   => false,
            ],
        ];

        foreach ($roles as $role) {
            $role['is_active'] = true;

            Role::updateOrCreate(
                ['code' => $role['code']],
                $role
            );
        }
    }
}
