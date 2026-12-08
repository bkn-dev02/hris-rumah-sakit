@extends('shared::layouts.app')

@section('title', 'Manajemen Gaji')

@section('content')
<div class="mx-auto max-w-7xl px-6 py-8">
    @if(session('success'))
    <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ session('success') }}</div>
    @endif
    @if($errors->any())
    <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
    @endif

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-xl font-bold text-[#1f4d3d]">Manajemen Gaji Pegawai</h1>
            <p class="mt-1 text-sm text-slate-500">Atur komponen gaji, siapkan slip bulanan, lalu terbitkan untuk pegawai.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if(auth()->user()->hasPermission('salary.view'))
            <a href="{{ route('salary.export', array_filter(['period' => $period, 'department_id' => $departmentId])) }}" class="inline-flex items-center gap-2 rounded-xl bg-[#1f4d3d] px-4 py-2.5 text-sm font-semibold text-white shadow-sm">
                <i class="fa-solid fa-file-excel"></i> Export Excel
            </a>
            @endif
            @if(auth()->user()->hasPermission('salary.manage'))
            <a href="{{ route('salary.types') }}" class="inline-flex items-center gap-2 rounded-xl border border-[#dfeee1] bg-white px-4 py-2.5 text-sm font-medium text-[#1f4d3d] shadow-sm">
                <i class="fa-solid fa-list-check"></i> Master Komponen
            </a>
            @endif
        </div>
    </div>

    <form method="GET" class="mt-6 flex flex-wrap items-end gap-3 rounded-2xl border border-[#dfeee1] bg-[#edf5ee] p-4">
        <div>
            <label for="period" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-[#1f4d3d]">Periode gaji</label>
            <input id="period" name="period" type="month" value="{{ $period }}" required
                class="rounded-xl border border-[#dfeee1] bg-white px-4 py-2.5 text-sm">
        </div>
        <div>
            <label for="department_id" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-[#1f4d3d]">Divisi / Departemen</label>
            <select id="department_id" name="department_id" class="min-w-56 rounded-xl border border-[#dfeee1] bg-white px-4 py-2.5 text-sm">
                <option value="">Semua divisi</option>
                @foreach($departments as $department)
                <option value="{{ $department->id }}" @selected((string) $departmentId===(string) $department->id)>{{ $department->name }}</option>
                @endforeach
            </select>
        </div>
        <button class="rounded-xl bg-[#173f34] px-5 py-2.5 text-sm font-semibold text-white">Tampilkan</button>
        <a href="{{ route('salary.index') }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-600">Reset filter</a>
    </form>

    <p class="mt-3 text-sm text-slate-500">
        Menampilkan {{ $employees->count() }} pegawai{{ $departmentId ? ' pada divisi terpilih' : ' aktif' }}.
    </p>

    <div class="mt-6 overflow-hidden rounded-2xl border border-[#dfeee1] bg-white shadow-sm">
        <div class="hidden grid-cols-12 gap-3 bg-[#1f4d3d] px-5 py-4 text-xs font-semibold uppercase tracking-wide text-white xl:grid">
            <div class="col-span-2">Pegawai</div>
            <div class="col-span-2 text-left">Gaji Pokok</div>
            <div class="col-span-1 text-left">Tunjangan</div>
            <div class="col-span-1 text-center">Lembur</div>
            <div class="col-span-1 text-right">Potongan</div>
            <div class="col-span-2 text-center">Total Diterima</div>
            <div class="col-span-1 text-left">Status slip</div>
            <div class="col-span-2 text-center">Aksi</div>
        </div>
        <div class="divide-y divide-slate-100">
            @forelse($employees as $employee)
            @php
            $slip = $slips->get($employee->id);
            @endphp
            <div class="grid grid-cols-2 items-center gap-3 px-5 py-4 hover:bg-[#edf5ee]/40 sm:grid-cols-4 xl:grid-cols-12">
                <div class="col-span-2 min-w-0 sm:col-span-2 xl:col-span-2">
                    <p class="truncate text-sm font-semibold text-[#1f4d3d]" title="{{ $employee->name }}">{{ $employee->name }}</p>
                    <p class="truncate text-xs text-slate-500">{{ $employee->employee_number }} · {{ $employee->currentPosition()?->name ?? '-' }}</p>
                </div>

                <div class="min-w-0 xl:col-span-2">
                    <p class="mb-1 text-[10px] font-semibold uppercase tracking-wide text-slate-400 xl:hidden">Gaji Pokok</p>
                    <p class="whitespace-nowrap text-[10px] text-slate-700 sm:text-xs xl:text-[10px]">{{ $slip ? 'Rp '.number_format($slip->base_salary, 2, ',', '.') : '-' }}</p>
                </div>

                <div class="min-w-0">
                    <p class="mb-1 text-[10px] font-semibold uppercase tracking-wide text-slate-400 xl:hidden">Tunjangan</p>
                    <p class="whitespace-nowrap text-[10px] text-slate-700 sm:text-xs xl:text-[10px]">{{ $slip ? 'Rp '.number_format($slip->total_allowances, 2, ',', '.') : '-' }}</p>
                </div>
                <div class="min-w-0 text-center">
                    <p class="mb-1 text-[10px] font-semibold uppercase tracking-wide text-slate-400 xl:hidden">Lembur</p>
                    <p class="whitespace-nowrap text-[10px] text-slate-700 sm:text-xs xl:text-[10px]">{{ $slip ? 'Rp '.number_format($slip->total_overtime, 2, ',', '.') : '-' }}</p>
                </div>
                <div class="min-w-0 text-right">
                    <p class="mb-1 text-[10px] font-semibold uppercase tracking-wide text-slate-400 xl:hidden">Potongan</p>
                    <p class="whitespace-nowrap text-[10px] text-slate-700 sm:text-xs xl:text-[10px]">{{ $slip ? 'Rp '.number_format($slip->total_deductions, 2, ',', '.') : '-' }}</p>
                </div>
                <div class="min-w-0 xl:col-span-2 text-center">
                    <p class="mb-1 text-[10px] font-semibold uppercase tracking-wide text-slate-400 xl:hidden">Total Diterima</p>
                    <p class="whitespace-nowrap text-[10px] font-semibold text-[#1f4d3d] sm:text-xs xl:text-[10px]">{{ $slip ? 'Rp '.number_format($slip->total, 2, ',', '.') : '-' }}</p>
                </div>
                <div class="col-span-1 min-w-0 xl:col-span-1">
                    <p class="mb-1 text-[10px] font-semibold uppercase tracking-wide text-slate-400 xl:hidden">Status slip</p>
                    @if($slip)
                    <span class="inline-flex rounded-full px-2 py-1 text-xs font-semibold {{ $slip->status === 'published' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
                        {{ $slip->status === 'published' ? 'Terbit' : 'Draft' }}
                    </span>
                    @else
                    <span class="text-xs text-slate-400">Belum disiapkan</span>
                    @endif
                </div>
                <div class="col-span-2 flex min-w-0 flex-col items-start gap-1 sm:col-span-4 sm:items-end xl:col-span-2">
                    @if(auth()->user()->hasPermission('salary.view'))
                    <a href="{{ route('salary.employee', array_merge(['employee' => $employee->id], request()->only(['period', 'department_id']))) }}" class="w-full max-w-[220px] rounded-lg border border-slate-200 px-3 py-2 text-center text-xs font-medium text-slate-600 hover:bg-slate-50">Riwayat & konfigurasi</a>
                    @endif
                    @if($slip)
                    <a href="{{ route('salary.slips.show', array_merge(['slip' => $slip->id], request()->only(['department_id']))) }}" class="w-full max-w-[220px] rounded-lg bg-[#edf5ee] px-3 py-2 text-center text-xs font-semibold text-[#1f4d3d]">Lihat slip</a>
                    @elseif(auth()->user()->hasPermission('salary.manage'))
                    <form method="POST" action="{{ route('salary.drafts.store', [$employee->id, $period]) }}" class="w-full max-w-[220px]">
                        @csrf
                        @if($departmentId)<input type="hidden" name="department_id" value="{{ $departmentId }}">@endif
                        <button class="w-full rounded-lg bg-[#1f4d3d] px-3 py-2 text-xs font-semibold text-white">Siapkan draft</button>
                    </form>
                    @endif
                </div>
            </div>
            @empty
            <div class="px-5 py-12 text-center text-sm text-slate-500">Tidak ada pegawai aktif.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection