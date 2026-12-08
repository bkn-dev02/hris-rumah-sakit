@extends('shared::layouts.app')

@section('title', 'Laporan Pegawai')

@section('content')
<div class="max-w-7xl mx-auto px-6 py-8">

    @if(session('success'))
    <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ session('success') }}</div>
    @endif

    @if(session('error'))
    <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ session('error') }}</div>
    @endif

    @if($errors->any())
    <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-inside list-disc">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-center gap-4">
            <a href="{{ route('dashboard.index') }}" class="w-10 h-10 flex items-center justify-center rounded-full bg-[#1f4d3d] hover:bg-[#173f34] transition duration-200 hover:-translate-x-1">
                <i class="fa fa-arrow-left text-md text-[#edf5ee]"></i>
            </a>
            <h1 class="text-lg font-bold text-[#1f4d3d]">Laporan Pegawai</h1>
        </div>
        <a href="{{ route('dailyreport.admin.export-pdf', request()->only(['mode','date','month','year','department_id','q'])) }}">
            <x-shared::button variant="primary" icon="fa-solid fa-file-pdf">
                <span class="text-[#edf5ee]">Export PDF</span>
            </x-shared::button>
        </a>
    </div>

    {{-- Ringkasan --}}
    <div class="mt-6 grid gap-4 sm:grid-cols-2">
        <div class="rounded-2xl border border-[#dfeee1] bg-white p-5 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-[#2a684f]">Laporan Masuk</p>
            <p class="mt-2 text-3xl font-bold text-[#1f4d3d]">{{ $summary['report_count'] }}</p>
        </div>
        <div class="rounded-2xl border border-[#dfeee1] bg-white p-5 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-[#2a684f]">Pegawai Belum Lapor</p>
            <p class="mt-2 text-3xl font-bold text-amber-600">{{ $summary['belum_count'] }}</p>
        </div>
    </div>

    {{-- Filter --}}
    <form method="GET" class="mt-6 rounded-md bg-[#edf5ee] p-5 shadow-md border border-[#dfeee1]">
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <div>
                <label class="mb-2 block text-xs font-semibold uppercase tracking-wide text-[#1f4d3d]">Mode Periode</label>
                <select name="mode" id="filter-mode" class="w-full rounded-xl border border-[#dfeee1] bg-white px-4 py-2.5 text-sm shadow-sm">
                    <option value="today" @selected($filters['mode']==='today')>Hari ini</option>
                    <option value="date" @selected($filters['mode']==='date')>Per tanggal</option>
                    <option value="month" @selected($filters['mode']==='month')>Per bulan</option>
                </select>
            </div>

            <div id="wrap-date" class="{{ $filters['mode']==='date' ? '' : 'hidden' }}">
                <label class="mb-2 block text-xs font-semibold uppercase tracking-wide text-[#1f4d3d]">Tanggal</label>
                <input type="date" name="date" value="{{ $filters['date'] ?? '' }}"
                    class="w-full rounded-xl border border-[#dfeee1] bg-white px-4 py-2.5 text-sm shadow-sm">
            </div>

            <div id="wrap-month" class="{{ $filters['mode']==='month' ? '' : 'hidden' }} flex gap-2">
                <div>
                    <label class="mb-2 block text-xs font-semibold uppercase tracking-wide text-[#1f4d3d]">Bulan</label>
                    <select name="month" class="w-full rounded-xl border border-[#dfeee1] bg-white px-4 py-2.5 text-sm shadow-sm">
                        @for($m=1;$m<=12;$m++)
                        <option value="{{ $m }}" @selected(($filters['month'] ?? now()->month)==$m)>{{ sprintf('%02d',$m) }}</option>
                        @endfor
                    </select>
                </div>
                <div>
                    <label class="mb-2 block text-xs font-semibold uppercase tracking-wide text-[#1f4d3d]">Tahun</label>
                    <input type="number" name="year" value="{{ $filters['year'] ?? now()->year }}"
                        class="w-full rounded-xl border border-[#dfeee1] bg-white px-4 py-2.5 text-sm shadow-sm">
                </div>
            </div>

            <div>
                <label class="mb-2 block text-xs font-semibold uppercase tracking-wide text-[#1f4d3d]">Divisi</label>
                <select name="department_id" class="w-full rounded-xl border border-[#dfeee1] bg-white px-4 py-2.5 text-sm shadow-sm">
                    <option value="">Semua divisi</option>
                    @foreach($departments as $department)
                    <option value="{{ $department->id }}" @selected((string)($filters['department_id'] ?? '')===(string)$department->id)>{{ $department->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="xl:col-span-2">
                <label class="mb-2 block text-xs font-semibold uppercase tracking-wide text-[#1f4d3d]">Cari (semua tanggal)</label>
                <input type="text" name="q" value="{{ $filters['search'] ?? '' }}" placeholder="Judul, isi laporan, nama / NIP pegawai"
                    class="w-full rounded-xl border border-[#dfeee1] bg-white px-4 py-2.5 text-sm shadow-sm">
            </div>

            <div class="flex items-end gap-3">
                <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-[#173f34] px-5 py-2.5 text-sm font-medium text-white shadow">
                    <i class="fa-solid fa-magnifying-glass"></i> Cari
                </button>
                <a href="{{ route('dailyreport.admin.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-600 hover:border-red-300 hover:text-red-600">
                    <i class="fa-solid fa-rotate-left"></i> Reset
                </a>
            </div>
        </div>
    </form>

    @if(!empty($filters['search']))
    <p class="mt-3 text-xs font-medium text-[#2a684f]">
        <i class="fa-solid fa-circle-info"></i> Mencari di semua tanggal untuk kata kunci &laquo;{{ e($filters['search']) }}&raquo;
    </p>
    @endif

    {{-- Tabs --}}
    <div class="mt-6 inline-flex rounded-xl border border-slate-200 bg-white p-1 shadow-sm">
        <a href="{{ route('dailyreport.admin.index', array_merge(request()->only(['mode','date','month','year','department_id','q']), ['tab'=>'sudah'])) }}"
            class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-medium {{ $filters['tab']==='sudah' ? 'bg-[#1f4d3d] text-white' : 'text-slate-500 hover:bg-[#edf5ee]' }}">
            Sudah Lapor <span class="rounded-full bg-emerald-500 px-2 text-xs text-white">{{ $summary['report_count'] }}</span>
        </a>
        <a href="{{ route('dailyreport.admin.index', array_merge(request()->only(['mode','date','month','year','department_id','q']), ['tab'=>'belum'])) }}"
            class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-medium {{ $filters['tab']==='belum' ? 'bg-[#1f4d3d] text-white' : 'text-slate-500 hover:bg-[#edf5ee]' }}">
            Belum Lapor <span class="rounded-full bg-amber-500 px-2 text-xs text-white">{{ $summary['belum_count'] }}</span>
        </a>
    </div>

    @if($filters['tab']==='belum')
        {{-- Belum lapor --}}
        @if($filters['mode']==='month' || !empty($filters['search']))
        <div class="mt-4 rounded-xl border border-[#dfeee1] bg-white p-10 text-center text-sm text-slate-400">
            Daftar "belum lapor" hanya tersedia untuk mode Hari ini / Per tanggal (tanpa kata kunci).
        </div>
        @else
        <div class="mt-4 overflow-hidden rounded-2xl border border-[#dfeee1] bg-white shadow-sm">
            <div class="hidden lg:grid lg:grid-cols-12 lg:gap-4 bg-[#1f4d3d] px-6 py-4 text-[#edf5ee] text-xs font-semibold uppercase tracking-wide">
                <div class="col-span-4"><i class="fa-solid fa-user"></i> Pegawai</div>
                <div class="col-span-3"><i class="fa-solid fa-building"></i> Divisi</div>
                <div class="col-span-3"><i class="fa-solid fa-clock"></i> Shift</div>
                <div class="col-span-2"><i class="fa-solid fa-business-time"></i> Jam</div>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse($employeesWithoutReport as $schedule)
                @php
                    $employee = $schedule->employee;
                    $division = $employee?->currentDepartment()?->name ?? '-';
                    $shift = $schedule->shift;
                    $start = $shift?->start_time ? \Carbon\Carbon::parse($shift->start_time)->format('H:i') : '-';
                    $end = $shift?->end_time ? \Carbon\Carbon::parse($shift->end_time)->format('H:i') : '-';
                    $isRunning = $filters['mode']!=='date'
                        ? \Carbon\Carbon::today()->isToday()
                        : (\Carbon\Carbon::createFromFormat('Y-m-d',$filters['date'])->isToday());
                    $shiftRunning = $isRunning && $shift && $shift->end_time && \Carbon\Carbon::now()->lt(\Carbon\Carbon::parse($shift->end_time));
                @endphp
                <div class="grid grid-cols-1 gap-2 px-6 py-4 lg:grid-cols-12 lg:items-center lg:gap-4">
                    <div class="lg:col-span-4">
                        <p class="text-sm font-semibold text-[#1f4d3d]">{{ $employee?->name ?? '-' }}</p>
                        <p class="text-xs text-gray-500">{{ $employee?->employee_number ?? '-' }}</p>
                    </div>
                    <div class="lg:col-span-3 text-sm text-[#2a684f]">{{ $division }}</div>
                    <div class="lg:col-span-3 text-sm text-[#2a684f]">
                        {{ $shift?->name ?? '-' }}
                        @if($shiftRunning)
                        <span class="ml-1 inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">Shift masih berjalan</span>
                        @endif
                    </div>
                    <div class="lg:col-span-2 text-sm text-[#2a684f]">{{ $start }} - {{ $end }}</div>
                </div>
                @empty
                <div class="px-6 py-16 text-center text-sm text-slate-400">
                    <i class="fa-solid fa-circle-check mb-3 block text-3xl text-emerald-300"></i>
                    Semua pegawai yang bertugas pada tanggal ini sudah membuat laporan.
                </div>
                @endforelse
            </div>
        </div>
        @endif
    @else
        {{-- Sudah lapor --}}
        <div class="mt-4 overflow-hidden rounded-2xl border border-[#dfeee1] bg-white shadow-sm">
            <div class="hidden lg:grid lg:grid-cols-12 lg:gap-4 bg-[#1f4d3d] px-6 py-4 text-[#edf5ee] text-xs font-semibold uppercase tracking-wide">
                <div class="col-span-3"><i class="fa-solid fa-user"></i> Pegawai</div>
                <div class="col-span-2"><i class="fa-solid fa-building"></i> Divisi</div>
                <div class="col-span-2"><i class="fa-solid fa-calendar"></i> Tanggal</div>
                <div class="col-span-2"><i class="fa-solid fa-clock"></i> Shift</div>
                <div class="col-span-2"><i class="fa-solid fa-file-lines"></i> Judul</div>
                <div class="col-span-1 text-center"><i class="fa-solid fa-list-check"></i></div>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse($reports as $report)
                @php
                    $employee = $report->schedule?->employee;
                    $division = $employee?->currentDepartment()?->name ?? '-';
                    $position = $employee?->currentPosition()?->name;
                    $shift = $report->schedule?->shift;
                    $shiftLabel = $shift ? ($shift->name.' ('.\Carbon\Carbon::parse($shift->start_time)->format('H:i').' - '.\Carbon\Carbon::parse($shift->end_time)->format('H:i').')') : '-';
                @endphp
                <div class="grid grid-cols-1 gap-2 px-6 py-4 hover:bg-[#edf5ee]/60 lg:grid-cols-12 lg:items-center lg:gap-4">
                    <div class="lg:col-span-3">
                        <p class="text-sm font-semibold text-[#1f4d3d]">{{ $employee?->name ?? '-' }}</p>
                        <p class="text-xs text-gray-500">{{ $position ?? '-' }}</p>
                    </div>
                    <div class="lg:col-span-2 text-sm text-[#2a684f]">{{ $division }}</div>
                    <div class="lg:col-span-2 text-sm text-[#2a684f]">{{ $report->schedule?->date?->format('Y-m-d') ?? '-' }}</div>
                    <div class="lg:col-span-2 text-sm text-[#2a684f]">{{ $shiftLabel }}</div>
                    <div class="lg:col-span-2 text-sm text-[#2a684f]">
                        <p class="truncate" title="{{ $report->title }}">{{ $report->title }}</p>
                        <p class="text-xs text-gray-400">{{ $report->submitted_at?->format('d M Y, H:i') }}</p>
                    </div>
                    <div class="lg:col-span-1 flex items-center justify-between lg:justify-end gap-2">
                        <span class="inline-flex items-center rounded-full bg-[#edf5ee] px-2 py-0.5 text-[11px] font-semibold text-[#1f4d3d]">{{ $report->activities_count }} kegiatan</span>
                        <a href="{{ route('dailyreport.admin.show', $report->id) }}" class="inline-flex items-center gap-1 rounded-lg bg-[#1f4d3d] px-3 py-2 text-xs font-medium text-white hover:bg-[#173f34]">
                            <i class="fa-solid fa-eye"></i> Detail
                        </a>
                    </div>
                </div>
                @empty
                <div class="px-6 py-16 text-center">
                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-[#edf5ee] text-[#1f4d3d]"><i class="fa-solid fa-folder-open text-xl"></i></div>
                    <h3 class="mt-4 text-sm font-semibold text-slate-800">Belum ada laporan</h3>
                    <p class="mx-auto mt-1 max-w-sm text-sm text-slate-500">Tidak ada laporan yang cocok dengan filter yang dipilih.</p>
                </div>
                @endforelse
            </div>
        </div>

        @if($reports->hasPages())
        <div class="mt-6">{{ $reports->links() }}</div>
        @endif
    @endif

</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const mode = document.getElementById('filter-mode');
        const wrapDate = document.getElementById('wrap-date');
        const wrapMonth = document.getElementById('wrap-month');
        if (!mode) return;
        const toggle = () => {
            wrapDate.classList.toggle('hidden', mode.value !== 'date');
            wrapMonth.classList.toggle('hidden', mode.value !== 'month');
            wrapMonth.classList.toggle('flex', mode.value === 'month');
        };
        mode.addEventListener('change', toggle);
        toggle();
    });
</script>
@endpush
@endsection