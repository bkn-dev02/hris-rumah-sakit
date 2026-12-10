<?php

use Database\Seeders\DatabaseSeeder;

test('fresh database seeding creates application roles and module permissions', function () {
    $this->seed(DatabaseSeeder::class);

    foreach ([
        'super-admin',
        'admin',
        'hrd',
        'direktur',
        'pegawai',
        'kepala_unit',
        'kepala_ruangan',
        'supervisor',
    ] as $roleCode) {
        $this->assertDatabaseHas('roles', [
            'code' => $roleCode,
            'is_active' => true,
        ]);
    }

    $this->assertDatabaseHas('permissions', ['code' => 'leave-requests.approve']);
    $this->assertDatabaseHas('permissions', ['code' => 'schedule.manage']);
    $this->assertDatabaseHas('attendance_statuses', [
        'code' => 'CUTI',
        'category' => 'exception',
        'determination_type' => 'manual',
        'is_active' => true,
    ]);
});
