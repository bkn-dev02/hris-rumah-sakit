<?php

namespace Modules\Attendance\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Modules\Attendance\Exports\Concerns\HasAttendanceReportTitle;

class AttendanceSummaryExport implements FromCollection, ShouldAutoSize, WithCustomStartCell, WithEvents, WithHeadings, WithMapping
{
    use HasAttendanceReportTitle;

    public function __construct(
        protected Collection $reportRows,
        protected string $periodLabel,
    ) {}

    public function collection(): Collection
    {
        return $this->reportRows;
    }

    public function headings(): array
    {
        return [
            'Nama Pegawai',
            'Posisi/Jabatan',
            'Departemen',
            'Jumlah Hadir',
            'Jumlah Izin',
            'Jumlah Cuti',
        ];
    }

    public function map($row): array
    {
        return [
            $row['employee_name'],
            $row['position_name'],
            $row['department_name'],
            $row['present_count'],
            $row['permission_count'],
            $row['leave_count'],
        ];
    }
}
