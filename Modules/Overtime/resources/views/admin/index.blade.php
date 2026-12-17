@extends('shared::layouts.app')

@section('title', 'Manajemen Lembur')

@section('content')
<div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 sm:py-8">
    @if (session('success'))
    <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ session('success') }}</div>
    @endif
    @if (session('error'))
    <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
    <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        @foreach ($errors->all() as $error)
        <p>{{ $error }}</p>
        @endforeach
    </div>
    @endif

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-[#2a684f]">Pengelolaan SDM</p>
            <h1 class="mt-1 text-2xl font-bold text-[#173f34]">Manajemen Lembur</h1>
            <p class="mt-1 text-sm text-slate-500">Tinjau dan proses pengajuan lembur pegawai.</p>
        </div>
        <a href="{{ route('overtime.export', ['month' => $filters['period_month'], 'status' => $filters['status'], 'q' => $filters['search']]) }}"
            class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#1f4d3d] px-4 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-[#173f34]">
            <i class="fa-solid fa-file-excel"></i> Export .xlsx
        </a>
    </div>

    <form method="GET" action="{{ route('overtime.index') }}" class="mt-6 grid gap-3 rounded-2xl border border-[#dfeee1] bg-[#edf5ee] p-4 sm:grid-cols-[1fr_2fr_auto] sm:items-end">
        <div>
            <label for="month" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-[#1f4d3d]">Bulan</label>
            <input id="month" name="month" type="month" value="{{ $filters['period_month'] }}"
                class="w-full rounded-xl border border-[#dfeee1] bg-white px-3 py-2.5 text-sm">
        </div>
        <div>
            <label for="q" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-[#1f4d3d]">Pencarian</label>
            <input id="q" name="q" type="search" value="{{ $filters['search'] }}" placeholder="Nama, jabatan, atau alasan"
                class="w-full rounded-xl border border-[#dfeee1] bg-white px-3 py-2.5 text-sm">
        </div>
        <div class="flex gap-2">
            <input type="hidden" name="status" value="{{ $filters['status'] }}">
            <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-[#173f34] px-4 py-2.5 text-sm font-medium text-white">
                <i class="fa-solid fa-magnifying-glass"></i> Cari
            </button>
            <a href="{{ route('overtime.index') }}" class="inline-flex items-center rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-600">Reset</a>
        </div>
    </form>

    @php
        $tabs = [
            'all' => 'All',
            'pending' => 'Menunggu',
            'approved' => 'Disetujui',
            'rejected' => 'Ditolak',
            'expired' => 'Kadaluarsa',
        ];
    @endphp
    <nav class="mt-5 flex flex-wrap gap-2" aria-label="Filter status">
        @foreach ($tabs as $tab => $label)
        <a href="{{ route('overtime.index', ['month' => $filters['period_month'], 'q' => $filters['search'], 'status' => $tab]) }}"
            class="inline-flex items-center gap-2 rounded-xl border px-4 py-2 text-sm font-medium {{ $filters['status'] === $tab ? 'border-[#1f4d3d] bg-[#1f4d3d] text-white' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}">
            {{ $label }}
            <span class="rounded-full px-2 py-0.5 text-xs {{ $filters['status'] === $tab ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' }}">{{ $counts[$tab] }}</span>
        </a>
        @endforeach
    </nav>

    <div class="mt-4 overflow-hidden rounded-2xl border border-[#dfeee1] bg-white shadow-sm">
        <div class="hidden grid-cols-12 gap-3 bg-[#1f4d3d] px-5 py-3 text-xs font-semibold uppercase tracking-wide text-[#edf5ee] lg:grid">
            <div class="col-span-3">Pegawai</div>
            <div class="col-span-2">Tanggal</div>
            <div class="col-span-2">Waktu</div>
            <div class="col-span-2">Durasi</div>
            <div class="col-span-2">Status</div>
            <div class="col-span-1 text-right">Detail</div>
        </div>
        <div class="divide-y divide-slate-100">
            @forelse ($requests as $overtime)
            @php
                $statusLabels = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'expired' => 'Kadaluarsa'];
                $statusClasses = [
                    'pending' => 'bg-amber-50 text-amber-700',
                    'approved' => 'bg-emerald-50 text-emerald-700',
                    'rejected' => 'bg-rose-50 text-rose-700',
                    'expired' => 'bg-slate-100 text-slate-600',
                ];
                $status = $overtime->status;
            @endphp
            <div class="grid grid-cols-1 gap-2 px-5 py-4 hover:bg-[#edf5ee]/40 sm:grid-cols-2 lg:grid-cols-12 lg:items-center lg:gap-3">
                <div class="lg:col-span-3">
                    <p class="text-sm font-semibold text-[#1f4d3d]">{{ $overtime->employee?->name ?? 'Pegawai tidak tersedia' }}</p>
                    <p class="text-xs text-slate-500">{{ $overtime->employee?->currentPosition()?->name ?? '-' }}</p>
                </div>
                <div class="text-sm text-slate-700 lg:col-span-2">{{ $overtime->overtime_date->translatedFormat('d M Y') }}</div>
                <div class="text-sm text-slate-700 lg:col-span-2">{{ substr($overtime->start_time, 0, 5) }} – {{ substr($overtime->end_time, 0, 5) }}</div>
                <div class="text-sm text-slate-700 lg:col-span-2" title="{{ $overtime->duration_minutes }} menit">{{ $overtime->duration_hours_label }}</div>
                <div class="lg:col-span-2">
                    <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusClasses[$status] ?? 'bg-slate-100 text-slate-600' }}">
                        {{ $statusLabels[$status] ?? $status }}
                    </span>
                </div>
                <div class="lg:col-span-1 lg:text-right">
                    <a href="{{ route('overtime.show', $overtime->id) }}" class="inline-flex items-center gap-1 text-sm font-medium text-[#1f4d3d] hover:underline">
                        Lihat <i class="fa-solid fa-chevron-right text-xs"></i>
                    </a>
                </div>
            </div>
            @empty
            <div class="px-5 py-14 text-center">
                <i class="fa-regular fa-folder-open text-3xl text-slate-300"></i>
                <p class="mt-3 text-sm font-medium text-slate-600">Tidak ada pengajuan lembur</p>
                <p class="mt-1 text-sm text-slate-400">Coba ubah bulan atau kata pencarian.</p>
            </div>
            @endforelse
        </div>
    </div>

    @if ($requests->hasPages())
    <div class="mt-5">{{ $requests->links() }}</div>
    @endif
</div>
@endsection
