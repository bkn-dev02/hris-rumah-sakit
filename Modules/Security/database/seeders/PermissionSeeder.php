<?php

namespace Modules\Security\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Security\Models\Permission;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['module' => 'Security', 'name' => 'Lihat Permission', 'code' => 'permissions.view'],
            ['module' => 'Security', 'name' => 'Tambah Permission', 'code' => 'permissions.create'],
            ['module' => 'Security', 'name' => 'Edit Permission', 'code' => 'permissions.update'],
            ['module' => 'Security', 'name' => 'Hapus Permission', 'code' => 'permissions.delete'],

            // Security - User
            ['module' => 'Security', 'name' => 'Lihat User', 'code' => 'users.view'],
            ['module' => 'Security', 'name' => 'Tambah User', 'code' => 'users.create'],
            ['module' => 'Security', 'name' => 'Edit User', 'code' => 'users.update'],
            ['module' => 'Security', 'name' => 'Hapus User', 'code' => 'users.delete'],
            ['module' => 'Security', 'name' => 'Lihat Riwayat Login', 'code' => 'login-histories.view'],
            ['module' => 'Security', 'name' => 'Lihat Log Activity', 'code' => 'activity-logs.view'],

            // Security - Role
            ['module' => 'Security', 'name' => 'Lihat Role', 'code' => 'roles.view'],
            ['module' => 'Security', 'name' => 'Tambah Role', 'code' => 'roles.create'],
            ['module' => 'Security', 'name' => 'Edit Role', 'code' => 'roles.update'],
            ['module' => 'Security', 'name' => 'Hapus Role', 'code' => 'roles.delete'],

            // Master - Department
            ['module' => 'Master', 'name' => 'Lihat Department', 'code' => 'departments.view'],
            ['module' => 'Master', 'name' => 'Tambah Department', 'code' => 'departments.create'],
            ['module' => 'Master', 'name' => 'Edit Department', 'code' => 'departments.update'],
            ['module' => 'Master', 'name' => 'Hapus Department', 'code' => 'departments.delete'],

            // Master - Position
            ['module' => 'Master', 'name' => 'Lihat Position', 'code' => 'positions.view'],
            ['module' => 'Master', 'name' => 'Tambah Position', 'code' => 'positions.create'],
            ['module' => 'Master', 'name' => 'Edit Position', 'code' => 'positions.update'],
            ['module' => 'Master', 'name' => 'Hapus Position', 'code' => 'positions.delete'],

            // Master - Employment Status
            ['module' => 'Master', 'name' => 'Lihat Status Kepegawaian', 'code' => 'employment-statuses.view'],
            ['module' => 'Master', 'name' => 'Tambah Status Kepegawaian', 'code' => 'employment-statuses.create'],
            ['module' => 'Master', 'name' => 'Edit Status Kepegawaian', 'code' => 'employment-statuses.update'],
            ['module' => 'Master', 'name' => 'Hapus Status Kepegawaian', 'code' => 'employment-statuses.delete'],

            // Master - Shift (tanpa update, sesuai pola versioning)
            ['module' => 'Master', 'name' => 'Lihat Shift', 'code' => 'shifts.view'],
            ['module' => 'Master', 'name' => 'Tambah/Ubah Shift', 'code' => 'shifts.create'],
            ['module' => 'Master', 'name' => 'Hapus Shift', 'code' => 'shifts.delete'],

            // Master - Employee
            ['module' => 'Master', 'name' => 'Lihat Employee', 'code' => 'employees.view'],
            ['module' => 'Master', 'name' => 'Tambah Employee', 'code' => 'employees.create'],
            ['module' => 'Master', 'name' => 'Edit Employee', 'code' => 'employees.update'],
            ['module' => 'Master', 'name' => 'Hapus Employee', 'code' => 'employees.delete'],

            // Attendance - Rekap & Koreksi
            ['module' => 'Attendance', 'name' => 'Lihat Rekap Absensi', 'code' => 'attendances.view'],
            ['module' => 'Attendance', 'name' => 'Koreksi Status Absensi', 'code' => 'attendances.correct'],

            // Attendance - Pengajuan Exception
            ['module' => 'Attendance', 'name' => 'Lihat Pengajuan Absensi', 'code' => 'attendance-exceptions.view'],
            ['module' => 'Attendance', 'name' => 'Approve/Reject Pengajuan Absensi', 'code' => 'attendance-exceptions.approve'],

            // Attendance - Lokasi Absensi
            ['module' => 'Attendance', 'name' => 'Lihat Lokasi Absensi', 'code' => 'attendance-locations.view'],
            ['module' => 'Attendance', 'name' => 'Tambah Lokasi Absensi', 'code' => 'attendance-locations.create'],
            ['module' => 'Attendance', 'name' => 'Edit Lokasi Absensi', 'code' => 'attendance-locations.update'],
            ['module' => 'Attendance', 'name' => 'Hapus Lokasi Absensi', 'code' => 'attendance-locations.delete'],

            // Attendance - Status Kehadiran
            ['module' => 'Attendance', 'name' => 'Lihat Status Kehadiran', 'code' => 'attendance-statuses.view'],
            ['module' => 'Attendance', 'name' => 'Tambah Status Kehadiran', 'code' => 'attendance-statuses.create'],
            ['module' => 'Attendance', 'name' => 'Edit Status Kehadiran', 'code' => 'attendance-statuses.update'],
            ['module' => 'Attendance', 'name' => 'Hapus Status Kehadiran', 'code' => 'attendance-statuses.delete'],
            // Attendance - Presensi Darurat
            ['module' => 'Attendance', 'name' => 'Approve Presensi Darurat', 'code' => 'emergency-attendance.approve'],

            // Schedul
            [
                'module' => 'Schedule',
                'name' => 'Kelola Jadwal',
                'code' => 'schedule.manage',
                'description' => 'Membuat dan mengubah jadwal kerja/libur pegawai per hari',
            ],
            [
                'module' => 'Schedule',
                'name' => 'Lihat Jadwal',
                'code' => 'schedule.view',
                'description' => 'Melihat jadwal dan distribusi pegawai per departemen/shift',
            ],
            [
                'module' => 'Schedule',
                'name' => 'Lihat SP Candidate',
                'code' => 'sp-candidates.view',
                'description' => 'Melihat daftar SP Candidate dan riwayat SP pegawai',
            ],
            [
                'module' => 'Schedule',
                'name' => 'Konfirmasi Manual SP',
                'code' => 'sp-candidates.confirm',
                'description' => 'Membuat Konfirmasi Manual untuk mencegah/membatalkan SP Candidate',
            ],
            [
                'module' => 'Schedule',
                'name' => 'Terbitkan Surat SP',
                'code' => 'sp-letters.issue',
                'description' => 'Memutuskan dan menerbitkan Surat Peringatan resmi',
            ],

            // Daily Report (Laporan Pegawai)
            [
                'module' => 'DailyReport',
                'name' => 'Lihat Laporan Pegawai',
                'code' => 'daily-reports.view',
                'description' => 'Melihat laporan harian pegawai, filter, detail, dan export PDF',
            ],

            // Overtime
            [
                'module' => 'Overtime',
                'name' => 'Lihat Manajemen Lembur',
                'code' => 'overtime.view',
                'description' => 'Melihat daftar dan detail pengajuan lembur',
            ],
            [
                'module' => 'Overtime',
                'name' => 'Proses Pengajuan Lembur',
                'code' => 'overtime.approve',
                'description' => 'Menyetujui atau menolak pengajuan lembur',
            ],
            [
                'module' => 'Salary',
                'name' => 'Lihat Manajemen Gaji',
                'code' => 'salary.view',
                'description' => 'Melihat konfigurasi dan rincian slip gaji pegawai',
            ],
            [
                'module' => 'Salary',
                'name' => 'Kelola Komponen Gaji',
                'code' => 'salary.manage',
                'description' => 'Mengelola histori gaji, tunjangan, pemotongan, dan koreksi slip',
            ],
            [
                'module' => 'Salary',
                'name' => 'Terbitkan Slip Gaji',
                'code' => 'salary.publish',
                'description' => 'Menerbitkan slip gaji agar dapat dilihat pegawai',
            ],
        ];

        foreach ($permissions as $permission) {
            Permission::updateOrCreate(
                ['code' => $permission['code']],
                $permission
            );
        }
    }
}
