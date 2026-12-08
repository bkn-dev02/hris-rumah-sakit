<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 18mm 15mm; }
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; margin: 0; }
        h1 { font-size: 18px; margin: 0 0 2px; color: #1f4d3d; text-align: center; }
        .subtitle { text-align: center; color: #4b5563; font-size: 10px; margin-bottom: 12px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .meta td { padding: 2px 6px; vertical-align: top; }
        .meta .label { color: #6b7280; width: 90px; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        table.data th { background: #1f4d3d; color: #ffffff; text-align: left; padding: 6px; font-size: 10px; }
        table.data td { border: 1px solid #d1d5db; padding: 5px 6px; vertical-align: top; }
        table.data tr:nth-child(even) td { background: #f3f7f4; }
        .report { page-break-inside: avoid; border: 1px solid #d1d5db; border-radius: 6px; padding: 10px; margin-bottom: 12px; }
        .report h3 { margin: 0 0 4px; font-size: 12px; color: #1f4d3d; }
        .report .head { color: #4b5563; font-size: 10px; margin-bottom: 6px; }
        .report .section { margin-top: 6px; }
        .report .section .title { font-weight: bold; color: #2a684f; font-size: 10px; text-transform: uppercase; }
        .report ol { margin: 3px 0 0 16px; padding: 0; }
        .report li { margin-bottom: 2px; }
        .none { color: #9ca3af; font-style: italic; font-size: 10px; }
        .page-break { page-break-before: always; }
        .footer-note { font-size: 9px; color: #9ca3af; text-align: right; margin-top: 8px; }
    </style>
</head>

<body>
    @php
        $divisionLabel = 'Semua divisi';
        if (!empty($filters['department_id'])) {
            $divisionLabel = \Modules\Master\Models\Department::find($filters['department_id'])?->name ?? 'Divisi';
        }
        $periodLabel = 'Hari ini ('.now()->toDateString().')';
        if (($filters['mode'] ?? null) === 'date' && !empty($filters['date'])) {
            $periodLabel = 'Tanggal '.$filters['date'];
        } elseif (($filters['mode'] ?? null) === 'month' && !empty($filters['month']) && !empty($filters['year'])) {
            $periodLabel = 'Bulan '.sprintf('%02d', $filters['month']).'/'.$filters['year'];
        }
        if (!empty($filters['search'])) {
            $periodLabel = 'Semua tanggal (pencarian: "'.$filters['search'].'")';
        }
    @endphp

    <h1>Laporan Pekerjaan Harian</h1>
    <div class="subtitle">Rumah Sakit Umum Kasih Insani</div>

    <table class="meta">
        <tr>
            <td class="label">Periode</td><td>: {{ $periodLabel }}</td>
            <td class="label">Divisi</td><td>: {{ $divisionLabel }}</td>
        </tr>
        <tr>
            <td class="label">Dicetak</td><td>: {{ $printedAt->format('d M Y, H:i') }}</td>
            <td class="label">Oleh</td><td>: {{ $printedBy }}</td>
        </tr>
        <tr>
            <td class="label">Total</td><td colspan="3">: {{ $reports->count() }} laporan</td>
        </tr>
    </table>

    {{-- Tabel ringkasan --}}
    <table class="data">
        <thead>
            <tr>
                <th style="width:22%">Pegawai</th>
                <th style="width:16%">Divisi</th>
                <th style="width:12%">Tanggal</th>
                <th style="width:16%">Shift</th>
                <th>Judul</th>
            </tr>
        </thead>
        <tbody>
            @forelse($reports as $report)
            @php
                $employee = $report->schedule?->employee;
                $shift = $report->schedule?->shift;
            @endphp
            <tr>
                <td>{{ $employee?->name ?? '-' }}</td>
                <td>{{ $employee?->currentDepartment()?->name ?? '-' }}</td>
                <td>{{ $report->schedule?->date?->format('Y-m-d') ?? '-' }}</td>
                <td>{{ $shift?->name ?? '-' }}</td>
                <td>{{ $report->title }}</td>
            </tr>
            @empty
            <tr><td colspan="5" class="none">Tidak ada laporan pada periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    {{-- Rincian tiap laporan --}}
    @foreach($reports as $report)
    @php
        $employee = $report->schedule?->employee;
        $shift = $report->schedule?->shift;
        $activities = $report->items->where('type','activity')->sortBy('sort_order')->pluck('content');
        $obstacles = $report->items->where('type','obstacle')->sortBy('sort_order')->pluck('content');
        $plans = $report->items->where('type','plan')->sortBy('sort_order')->pluck('content');
    @endphp
    <div class="report">
        <h3>{{ $report->title }}</h3>
        <div class="head">
            {{ $employee?->name ?? '-' }} · {{ $employee?->currentDepartment()?->name ?? '-' }}
            · {{ $report->schedule?->date?->format('Y-m-d') ?? '-' }}
            @if($shift) · {{ $shift->name }} ({{ \Carbon\Carbon::parse($shift->start_time)->format('H:i') }} - {{ \Carbon\Carbon::parse($shift->end_time)->format('H:i') }}) @endif
            · Kirim {{ $report->submitted_at?->format('d M Y, H:i') }}
        </div>

        <div class="section">
            <span class="title">Kegiatan</span>
            @if($activities->isNotEmpty())
            <ol>@foreach($activities as $a)<li>{{ $a }}</li>@endforeach</ol>
            @else<span class="none"> -</span>@endif
        </div>
        <div class="section">
            <span class="title">Kendala</span>
            @if($obstacles->isNotEmpty())
            <ol>@foreach($obstacles as $o)<li>{{ $o }}</li>@endforeach</ol>
            @else<span class="none"> -</span>@endif
        </div>
        <div class="section">
            <span class="title">Rencana</span>
            @if($plans->isNotEmpty())
            <ol>@foreach($plans as $p)<li>{{ $p }}</li>@endforeach</ol>
            @else<span class="none"> -</span>@endif
        </div>
    </div>
    @endforeach

    {{-- Pegawai belum membuat laporan (mode tanggal/hari ini) --}}
    @if($employeesWithoutReport->isNotEmpty())
    <div class="page-break"></div>
    <h1 style="font-size:15px;">Pegawai yang Belum Membuat Laporan</h1>
    <div class="subtitle">{{ $periodLabel }} · {{ $divisionLabel }}</div>
    <table class="data">
        <thead>
            <tr>
                <th style="width:30%">Pegawai</th>
                <th style="width:22%">Divisi</th>
                <th style="width:24%">Shift</th>
                <th>Jam</th>
            </tr>
        </thead>
        <tbody>
            @foreach($employeesWithoutReport as $schedule)
            @php
                $employee = $schedule->employee;
                $shift = $schedule->shift;
            @endphp
            <tr>
                <td>{{ $employee?->name ?? '-' }}</td>
                <td>{{ $employee?->currentDepartment()?->name ?? '-' }}</td>
                <td>{{ $shift?->name ?? '-' }}</td>
                <td>{{ $shift?->start_time ? \Carbon\Carbon::parse($shift->start_time)->format('H:i') : '-' }} - {{ $shift?->end_time ? \Carbon\Carbon::parse($shift->end_time)->format('H:i') : '-' }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @endif

    <div class="footer-note">Dibuat otomatis oleh sistem · {{ $printedAt->format('d M Y, H:i') }}</div>
</body>

</html>