<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 14mm; }
        body { font-family: DejaVu Sans, sans-serif; color: #1f2937; font-size: 11px; }
        h1 { margin: 0 0 4px; color: #1f4d3d; text-align: center; font-size: 18px; }
        .subtitle { margin-bottom: 18px; color: #64748b; text-align: center; font-size: 11px; }
        .meta { margin: 0 0 14px; text-align: center; color: #475569; }
    </style>
</head>
<body>
    <h1>Rekap Absensi Pegawai</h1>
    <div class="subtitle">{{ $monthLabel }} · {{ $departmentLabel }}</div>
    <p class="meta">Hadir mencakup kehadiran tepat waktu maupun terlambat. Izin dihitung dari pengajuan pengecualian yang disetujui.</p>
    @include('attendance::attendances._export-pdf-table')
</body>
</html>
