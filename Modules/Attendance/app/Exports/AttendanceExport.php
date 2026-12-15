<?php

namespace Modules\Attendance\Exports;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Modules\Attendance\Exports\Concerns\HasAttendanceReportTitle;
use Modules\Attendance\Models\Attendance;

class AttendanceExport implements FromQuery, ShouldAutoSize, WithCustomStartCell, WithEvents, WithHeadings, WithMapping
{
    use HasAttendanceReportTitle;

    public function __construct(
        protected Carbon $startDate,
        protected Carbon $endDate,
        protected string $periodLabel,
    ) {}

    public function query(): Builder
    {
        return Attendance::query()
            ->with([
                'employee' => fn($query) => $query->withTrashed(),
                'employee.placements' => fn($query) => $query
                    ->where('start_date', '<=', $this->endDate->copy()->endOfDay()->format('Y-m-d H:i:s'))
                    ->where(fn($query) => $query
                        ->whereNull('end_date')
                        ->orWhere('end_date', '>=', $this->startDate->copy()->startOfDay()->format('Y-m-d H:i:s')))
                    ->with(['department', 'position'])
                    ->orderByDesc('start_date'),
                'checkIn',
                'checkOut',
                'status',
            ])
            ->whereBetween('work_date', [
                $this->startDate->copy()->startOfDay()->format('Y-m-d H:i:s'),
                $this->endDate->copy()->endOfDay()->format('Y-m-d H:i:s'),
            ])
            ->orderBy('work_date')
            ->orderBy('employee_id');
    }

    public function headings(): array
    {
        return [
            'Tanggal',
            'Nama Pegawai',
            'Posisi',
            'Divisi',
            'Jam Masuk',
            'Jam Pulang',
            'Status Absensi',
        ];
    }

    public function map($attendance): array
    {
        if (! $attendance instanceof Attendance) {
            throw new \UnexpectedValueException('Data export absensi tidak valid.');
        }

        $workDate = $attendance->work_date->copy()->startOfDay();
        $placement = $attendance->employee?->placements->first(
            fn($placement) => $placement->start_date->lte($workDate)
                && ($placement->end_date === null || $placement->end_date->gte($workDate))
        );
        $statusLabel = match (true) {
            $attendance->status?->code === 'CUTI' => $attendance->status->name,
            $attendance->status?->code === 'ABSEN' => $attendance->status->name,
            is_null($attendance->check_out_id) => 'Belum Check Out',
            is_null($attendance->attendance_status_id) => 'Perlu Review',
            default => $attendance->status?->name ?? '-',
        };

        return [
            $attendance->work_date->format('Y-m-d'),
            $attendance->employee?->name ?? '-',
            $placement?->position?->name ?? '-',
            $placement?->department?->name ?? '-',
            $attendance->checkIn?->checked_at?->format('H:i') ?? '-',
            $attendance->checkOut?->checked_at?->format('H:i') ?? '-',
            $statusLabel,
        ];
    }
}
