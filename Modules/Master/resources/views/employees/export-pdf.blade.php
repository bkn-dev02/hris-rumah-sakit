<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 15mm; }
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; margin: 0; }
        h1 { font-size: 18px; margin: 0 0 2px; color: #1f4d3d; text-align: center; }
        .subtitle { text-align: center; color: #4b5563; font-size: 10px; margin-bottom: 12px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .meta td { padding: 2px 6px; vertical-align: top; }
        .meta .label { color: #6b7280; width: 110px; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        table.data th { background: #1f4d3d; color: #ffffff; text-align: left; padding: 6px; font-size: 10px; }
        table.data td { border: 1px solid #d1d5db; padding: 5px 6px; vertical-align: top; }
        table.data tr:nth-child(even) td { background: #f3f7f4; }
        .sub { color: #4b5563; font-size: 9px; }
        .none { color: #9ca3af; font-style: italic; font-size: 10px; }
        .footer-note { font-size: 9px; color: #9ca3af; text-align: right; margin-top: 8px; }
    </style>
</head>

<body>
    <h1>Daftar Pegawai</h1>
    <div class="subtitle">Rumah Sakit Umum Kasih Insani</div>

    <table class="meta">
        <tr>
            <td class="label">Departemen</td><td>: {{ $departmentName }}</td>
            <td class="label">Status</td><td>: {{ $trashed ? 'Nonaktif' : 'Aktif' }}</td>
        </tr>
        <tr>
            <td class="label">Urutan</td><td>: Nama pegawai (A-Z)</td>
            <td class="label">Total</td><td>: {{ $employees->count() }} pegawai</td>
        </tr>
        <tr>
            <td class="label">Dicetak</td><td colspan="3">: {{ $printedAt->format('d M Y, H:i') }} oleh {{ $printedBy }}</td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th style="width:4%">No</th>
                <th style="width:20%">Pegawai</th>
                <th style="width:12%">NIP</th>
                <th style="width:15%">Departemen</th>
                <th style="width:15%">Posisi</th>
                <th style="width:12%">Status Kepegawaian</th>
                <th style="width:11%">Telp/WA</th>
                <th style="width:11%">Masa Kerja</th>
                <th style="width:8%">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($employees as $employee)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td>
                    {{ $employee->name ?? '-' }}
                    @if($employee->profession)
                    <div class="sub">{{ $employee->profession }}</div>
                    @endif
                </td>
                <td>{{ $employee->employee_number ?? '-' }}</td>
                <td>{{ $employee->currentDepartment()?->name ?? '-' }}</td>
                <td>{{ $employee->position ?? '-' }}</td>
                <td>{{ $employee->employmentStatus->name ?? '-' }}</td>
                <td>{{ $employee->phone ?? '-' }}</td>
                <td>{{ $employee->work_duration ?? '-' }}</td>
                <td>{{ $employee->trashed() ? 'Nonaktif' : 'Aktif' }}</td>
            </tr>
            @empty
            <tr><td colspan="9" class="none">Tidak ada data pegawai pada filter yang dipilih.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer-note">Dibuat otomatis oleh sistem · {{ $printedAt->format('d M Y, H:i') }}</div>
</body>

</html>
