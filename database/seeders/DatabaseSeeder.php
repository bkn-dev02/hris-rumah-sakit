<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Modules\Attendance\Database\Seeders\AttendanceDatabaseSeeder;
use Modules\Leave\Database\Seeders\LeaveDatabaseSeeder;
use Modules\Master\Database\Seeders\MasterDatabaseSeeder;
use Modules\Schedule\Database\Seeders\ScheduleDatabaseSeeder;
use Modules\Security\Database\Seeders\SecurityDatabaseSeeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            SecurityDatabaseSeeder::class,
            MasterDatabaseSeeder::class,
            AttendanceDatabaseSeeder::class,
            LeaveDatabaseSeeder::class,
            ScheduleDatabaseSeeder::class,
        ]);
    }
}
