<?php

namespace Modules\Overtime\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Modules\Overtime\Models\OvertimeRequest;

class OvertimeExport implements FromCollection, WithHeadings, WithMapping
{
    public function __construct(
        protected Collection $requests
    ) {}

    public function collection(): Collection
    {
        return $this->requests;
    }

    public function headings(): array
    {
        return [
            'Nama Pegawai',
            'Jabatan',
            'Tanggal',
            'Jam Mulai',
            'Jam Selesai',
            'Durasi (menit)',
            'Alasan',
            'Status',
            'Nominal Disetujui',
            'Catatan Penolakan',
            'Batas Pengajuan',
        ];
    }

    public function map($request): array
    {
        if (! $request instanceof OvertimeRequest) {
            throw new \UnexpectedValueException('Data export lembur tidak valid.');
        }

        return [
            $request->employee?->name ?? '-',
            $request->employee?->currentPosition()?->name ?? '-',
            $request->overtime_date->format('Y-m-d'),
            substr($request->start_time, 0, 5),
            substr($request->end_time, 0, 5),
            $request->duration_minutes,
            $request->reason,
            $request->status,
            $request->approved_amount,
            $request->reject_note,
            $request->expires_at?->format('Y-m-d H:i:s'),
        ];
    }
}
