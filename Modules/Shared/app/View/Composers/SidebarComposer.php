<?php

namespace Modules\Shared\View\Composers;

use Illuminate\View\View;

class SidebarComposer
{
    public function compose(View $view): void
    {
        $roleCodes = request()->user()?->roles()->pluck('code')->all() ?? [];
        $canViewMaster = (bool) array_intersect(
            $roleCodes,
            ['super-admin', 'admin', 'hrd', 'direktur', 'kepala_ruangan', 'kepala_unit']
        );
        $canViewRestrictedMaster = (bool) array_intersect(
            $roleCodes,
            ['super-admin', 'admin', 'hrd', 'direktur']
        );
        $canViewDailyReports = request()->user()?->hasPermission('daily-reports.view') ?? false;
        $canViewOvertime = request()->user()?->hasPermission('overtime.view') ?? false;
        $canViewSalary = request()->user()?->hasPermission('salary.view') ?? false;
        $canViewIjin = (bool) array_intersect($roleCodes, ['hrd', 'admin', 'super-admin']);

        $menus = [
            [
                'label' => 'Dashboard',
                'icon' => 'fa-solid fa-gauge',
                'route' => 'dashboard.index',
                'active' => ['dashboard.*'],
            ],
            [
                'label' => 'Data Masters',
                'icon' => 'fa-solid fa-users',
                'route' => 'master.index',
                'active' => ['master.*'],
                'children' => [
                    [
                        'label' => 'Manajemen Pegawai',
                        'icon' => 'fa-solid fa-user',
                        'route' => 'master.employees.index',
                        'active' => ['master.employees.*'],
                    ],
                    [
                        'label' => 'Manajemen Department',
                        'icon' => 'fa-solid fa-building',
                        'route' => 'master.departments.index',
                        'active' => ['master.departments.*'],
                    ],
                    [
                        'label' => 'Manajemen Position',
                        'icon' => 'fa-solid fa-briefcase',
                        'route' => 'master.positions.index',
                        'active' => ['master.positions.*'],
                    ],
                    [
                        'label' => 'Manejemen Shift',
                        'icon' => 'fa-solid fa-clock',
                        'route' => 'master.shifts.index',
                        'active' => ['master.shifts.*'],
                    ],
                    [
                        'label' => 'Status Kepegawaian',
                        'icon' => 'fa-solid fa-user-tag',
                        'route' => 'master.employment-statuses.index',
                        'active' => ['master.employment-statuses.*'],
                        'permission' => 'employment-statuses.view',
                    ],
                ],
            ],
            [
                'label' => 'Attendance',
                'icon' => 'fa-solid fa-fingerprint',
                'route' => 'attendance.index',
                'active' => ['attendance.index', 'attendance.attendances.*'],
                'children' => [
                    [
                        'label' => 'Rekap Absensi',
                        'icon' => 'fa-solid fa-calendar-check',
                        'route' => 'attendance.attendances.index',
                        'active' => ['attendance.attendances.*'],
                        'permission' => 'attendances.view',
                    ],
                    [
                        'label' => 'Presensi Darurat',
                        'icon' => 'fa-solid fa-triangle-exclamation',
                        'route' => 'attendance.emergency.index',
                        'active' => ['attendance.emergency.*'],
                        'permission' => 'emergency-attendance.approve',
                    ],
                    [
                        'label' => 'Pengajuan',
                        'icon' => 'fa-solid fa-file-signature',
                        'route' => 'attendance.exception-requests.index',
                        'active' => ['attendance.exception-requests.*'],
                        'permission' => 'attendance-exceptions.view',
                    ],
                    [
                        'label' => 'Lokasi Absensi',
                        'icon' => 'fa-solid fa-location-dot',
                        'route' => 'attendance.locations.index',
                        'active' => ['attendance.locations.*'],
                        'permission' => 'attendance-locations.view',
                    ],
                    [
                        'label' => 'Status Kehadiran',
                        'icon' => 'fa-solid fa-list-check',
                        'route' => 'attendance.statuses.index',
                        'active' => ['attendance.statuses.*'],
                        'permission' => 'attendance-statuses.view',
                    ],
                ],
            ],
            [
                'label' => 'Jadwal & SP',
                'icon' => 'fa-solid fa-calendar-week',
                'route' => 'schedule.index',
                'active' => ['schedule.index', 'schedule.sp-candidates.*', 'schedule.ijin.*', 'schedule.tukar-shift.*'],
                'children' => [
                    [
                        'label' => 'Jadwal Mingguan',
                        'icon' => 'fa-solid fa-table-cells',
                        'route' => 'schedule.index',
                        'active' => ['schedule.index'],
                        'permission' => 'schedule.view',
                    ],
                    [
                        'label' => 'SP Candidate',
                        'icon' => 'fa-solid fa-triangle-exclamation',
                        'route' => 'schedule.sp-candidates.index',
                        'active' => ['schedule.sp-candidates.*'],
                        'permission' => 'sp-candidates.view',
                    ],
                    [
                        'label' => 'Review Bulanan',
                        'icon' => 'fa-solid fa-calendar-days',
                        'route' => 'schedule.monthly-grid.index',
                        'active' => ['schedule.monthly-grid.*'],
                        'permission' => 'schedule.view',
                    ],
                    [
                        'label' => 'Ijin / Tukar Jadwal',
                        'icon' => 'fa-solid fa-arrow-right-arrow-left',
                        'route' => 'schedule.ijin.index',
                        'active' => ['schedule.ijin.*'],
                    ],
                    [
                        'label' => 'Tukar Shift',
                        'icon' => 'fa-solid fa-repeat',
                        'route' => 'schedule.tukar-shift.index',
                        'active' => ['schedule.tukar-shift.*'],
                    ],
                ],
            ],
            [
                'label' => 'Manajemen Cuti',
                'icon' => 'fa-solid fa-calendar-days',
                'route' => 'leave.index',
                'active' => ['leave.index'],
                'children' => [
                    [
                        'label' => 'Pengajuan Cuti',
                        'icon' => 'fa-solid fa-file-signature',
                        'route' => 'leave.requests.index',
                        'active' => ['leave.requests.index'],
                        'permission' => 'leave-requests.view',
                    ],
                    [
                        'label' => 'Jenis Cuti',
                        'icon' => 'fa-solid fa-list-ul',
                        'route' => 'leave.leave-types.index',
                        'active' => ['leave.leave-types.*'],
                        'permission' => 'leave-types.manage',
                    ],
                ],
            ],
            [
                'label' => 'Laporan Pegawai',
                'icon' => 'fa-solid fa-file-lines',
                'route' => 'dailyreport.admin.index',
                'active' => ['dailyreport.admin.*'],
                'permission' => 'daily-reports.view',
            ],
            [
                'label' => 'Manajemen Lembur',
                'icon' => 'fa-solid fa-business-time',
                'route' => 'overtime.index',
                'active' => ['overtime.*'],
                'permission' => 'overtime.view',
            ],
            [
                'label' => 'Manajemen Gaji',
                'icon' => 'fa-solid fa-money-bill-wave',
                'route' => 'salary.index',
                'active' => ['salary.*'],
                'permission' => 'salary.view',
            ],
            [
                'label' => 'Security & Account',
                'icon' => 'fa-solid fa-shield-halved',
                'route' => 'security.index',
                'active' => ['security.index'],
                'children' => [
                    [
                        'label' => 'User Management',
                        'icon' => 'fa-solid fa-user',
                        'route' => 'security.users.index',
                        'active' => ['security.users.*'],
                    ],
                    [
                        'label' => 'Role Management',
                        'icon' => 'fa-solid fa-user-tag',
                        'route' => 'security.roles.index',
                        'active' => ['security.roles.*'],
                    ],
                    [
                        'label' => 'Permission',
                        'icon' => 'fa-solid fa-key',
                        'route' => 'security.permissions.index',
                        'active' => ['security.permissions.*'],
                        'permission' => 'permissions.view',
                    ],
                    [
                        'label' => 'Riwayat Login',
                        'icon' => 'fa-solid fa-clock-rotate-left',
                        'route' => 'security.login-histories.index',
                        'active' => ['security.login-histories.*'],
                        'permission' => 'login-histories.view',
                    ],
                    [
                        'label' => 'Log Activity',
                        'icon' => 'fa-solid fa-list-check',
                        'route' => 'security.activity-logs.index',
                        'active' => ['security.activity-logs.*'],
                        'permission' => 'activity-logs.view',
                    ],
                ],
            ],
        ];

        if (! $canViewMaster) {
            $menus = collect($menus)
                ->reject(fn ($menu) => $menu['label'] === 'Data Masters')
                ->values()
                ->all();
        }

        if (! $canViewDailyReports) {
            $menus = collect($menus)
                ->reject(fn ($menu) => $menu['label'] === 'Laporan Pegawai')
                ->values()
                ->all();
        }

        if (! $canViewOvertime) {
            $menus = collect($menus)
                ->reject(fn ($menu) => $menu['label'] === 'Manajemen Lembur')
                ->values()
                ->all();
        }

        if (! $canViewSalary) {
            $menus = collect($menus)
                ->reject(fn ($menu) => $menu['label'] === 'Manajemen Gaji')
                ->values()
                ->all();
        }

        if (! $canViewIjin) {
            $menus = collect($menus)
                ->map(function ($menu) {
                    if ($menu['label'] === 'Jadwal & SP') {
                        $menu['children'] = collect($menu['children'])
                            ->reject(fn ($child) => in_array($child['label'], ['Ijin / Tukar Jadwal', 'Tukar Shift'], true))
                            ->values()
                            ->all();
                    }

                    return $menu;
                })
                ->all();
        }

        if (! $canViewRestrictedMaster) {
            $menus = collect($menus)
                ->map(function ($menu) {
                    if ($menu['label'] === 'Data Masters') {
                        $menu['children'] = collect($menu['children'])
                            ->reject(fn ($child) => in_array($child['label'], [
                                'Manajemen Department',
                                'Manajemen Position',
                                'Status Kepegawaian',
                            ], true))
                            ->values()
                            ->all();
                    }

                    if ($menu['label'] === 'Attendance') {
                        $menu['children'] = collect($menu['children'])
                            ->reject(fn ($child) => in_array($child['label'], [
                                'Lokasi Absensi',
                                'Pengajuan',
                                'Status Kehadiran',
                            ], true))
                            ->values()
                            ->all();
                    }

                    if ($menu['label'] === 'Manajemen Cuti') {
                        $menu['children'] = collect($menu['children'])
                            ->reject(fn ($child) => $child['label'] === 'Jenis Cuti')
                            ->values()
                            ->all();
                    }

                    if ($menu['label'] === 'Security & Account') {
                        return [
                            'label' => 'Profil Saya',
                            'icon' => 'fa-solid fa-user-pen',
                            'route' => 'profile.show',
                            'active' => ['profile.*'],
                        ];
                    }

                    return $menu;
                })
                ->all();
        }

        $isEmployeeOnly = in_array('pegawai', $roleCodes, true)
            && ! array_intersect($roleCodes, [
                'super-admin',
                'admin',
                'hrd',
                'direktur',
                'kepala_unit',
                'kepala_ruangan',
            ]);

        if ($isEmployeeOnly) {
            $menus = collect($menus)
                ->map(function ($menu) {
                    if ($menu['label'] !== 'Attendance') {
                        return $menu;
                    }

                    return [
                        'label' => 'Riwayat Absensi',
                        'icon' => 'fa-solid fa-clock-rotate-left',
                        'route' => 'attendance.attendances.history',
                        'active' => ['attendance.attendances.history'],
                    ];
                })
                ->all();

            $menus = collect($menus)
                ->map(function ($menu) {
                    if ($menu['label'] !== 'Jadwal & SP') {
                        return $menu;
                    }

                    return [
                        'label' => 'Jadwal Saya',
                        'icon' => 'fa-solid fa-calendar-days',
                        'route' => 'schedule.monthly-grid.personal',
                        'active' => ['schedule.monthly-grid.personal'],
                    ];
                })
                ->all();

            $menus = collect($menus)
                ->map(function ($menu) {
                    if ($menu['label'] !== 'Manajemen Cuti') {
                        return $menu;
                    }

                    return [
                        'label' => 'Riwayat Cuti',
                        'icon' => 'fa-solid fa-calendar-days',
                        'route' => 'leave.index',
                        'active' => ['leave.index'],
                    ];
                })
                ->all();
        }

        $openMenu = collect($menus)->first(function ($menu) {
            if (! isset($menu['children'])) {
                return false;
            }

            $patterns = collect($menu['children'])
                ->flatMap(fn ($child) => $child['active'])
                ->all();

            return request()->routeIs(...$patterns);
        })['label'] ?? '';

        $view->with(compact('menus', 'openMenu'));
    }
}
