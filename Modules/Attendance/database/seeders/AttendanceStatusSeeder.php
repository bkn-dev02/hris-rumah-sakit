<?php

namespace Modules\Attendance\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Attendance\Models\AttendanceStatus;

class AttendanceStatusSeeder extends Seeder
{
    public function run(): void
    {
        $statuses = [
            [
                'code' => 'HADIR',
                'name' => 'Hadir',
                'category' => 'normal',
                'determination_type' => 'auto',
                'is_active' => true,
            ],
            [
                'code' => 'ABSEN',
                'name' => 'Absen',
                'category' => 'exception',
                'determination_type' => 'auto',
                'is_active' => true,
            ],
            [
                'code' => 'TERLAMBAT',
                'name' => 'Terlambat',
                'category' => 'exception',
                'determination_type' => 'auto',
                'is_active' => true,
            ],
            [
                'code' => 'PULANG_CEPAT',
                'name' => 'Pulang Cepat',
                'category' => 'exception',
                'determination_type' => 'auto',
                'is_active' => true,
            ],
            [
                'code' => 'LUPA_CHECKOUT',
                'name' => 'Lupa Check-out',
                'category' => 'review',
                'determination_type' => 'auto',
                'is_active' => true,
            ],
            [
                'code' => 'CUTI',
                'name' => 'Cuti',
                'category' => 'exception',
                'determination_type' => 'manual',
                'is_active' => true,
            ],
        ];

        foreach ($statuses as $attributes) {
            $status = AttendanceStatus::withTrashed()
                ->where('code', $attributes['code'])
                ->first();

            if (! $status) {
                AttendanceStatus::query()->create($attributes);

                continue;
            }

            if ($status->trashed()) {
                $status->restore();
            }

            $status->forceFill([
                'category' => $attributes['category'],
                'determination_type' => $attributes['determination_type'],
                'is_active' => true,
            ])->save();
        }
    }
}
