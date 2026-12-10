@extends('shared::layouts.app')

@section('title', 'Preview Export Rekap Absensi')

@section('content')
<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6">
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-xl font-bold text-[#1f4d3d]">Preview Rekap Absensi</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $monthLabel }} · {{ $departmentLabel }}</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('attendance.attendances.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50">Kembali</a>
            <a href="{{ route('attendance.attendances.export.pdf', [
                'month' => $filters['month'],
                'year' => $filters['year'],
                'department_id' => $filters['department_id'] ?? 'all',
            ]) }}" class="rounded-lg bg-rose-700 px-4 py-2 text-sm font-medium text-white hover:bg-rose-800">
                Unduh PDF
            </a>
        </div>
    </div>

    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        @include('attendance::attendances._export-pdf-table')
    </div>
</div>
@endsection
