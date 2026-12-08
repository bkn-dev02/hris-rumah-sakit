@extends('shared::layouts.app')

@section('title', 'Detail Laporan')

@section('content')
<div class="max-w-5xl mx-auto px-6 py-8">

    <div class="flex items-center gap-4">
        <a href="{{ route('dailyreport.admin.index', request()->only(['mode','date','month','year','department_id','q','tab'])) }}"
            class="w-10 h-10 flex items-center justify-center rounded-full bg-[#1f4d3d] hover:bg-[#173f34] transition duration-200 hover:-translate-x-1">
            <i class="fa fa-arrow-left text-md text-[#edf5ee]"></i>
        </a>
        <h1 class="text-lg font-bold text-[#1f4d3d]">Detail Laporan Harian</h1>
    </div>

    @php
        $employee = $report->schedule?->employee;
        $division = $employee?->currentDepartment()?->name ?? '-';
        $position = $employee?->currentPosition()?->name ?? '-';
        $shift = $report->schedule?->shift;
        $groups = [
            'activity' => ['label' => 'Kegiatan', 'icon' => 'fa-list-check', 'color' => 'emerald'],
            'obstacle' => ['label' => 'Kendala', 'icon' => 'fa-triangle-exclamation', 'color' => 'amber'],
            'plan' => ['label' => 'Rencana', 'icon' => 'fa-forward', 'color' => 'sky'],
        ];
    @endphp

    <div class="mt-6 rounded-2xl border border-[#dfeee1] bg-white p-6 shadow-sm">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-[#2a684f]">Pegawai</p>
                <p class="mt-1 text-sm font-semibold text-[#1f4d3d]">{{ $employee?->name ?? '-' }}</p>
                <p class="text-xs text-gray-500">{{ $position }} · {{ $employee?->employee_number ?? '-' }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-[#2a684f]">Divisi</p>
                <p class="mt-1 text-sm text-[#1f4d3d]">{{ $division }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-[#2a684f]">Tanggal</p>
                <p class="mt-1 text-sm text-[#1f4d3d]">{{ $report->schedule?->date?->format('Y-m-d') ?? '-' }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-[#2a684f]">Shift</p>
                <p class="mt-1 text-sm text-[#1f4d3d]">
                    @if($shift)
                    {{ $shift->name }} ({{ \Carbon\Carbon::parse($shift->start_time)->format('H:i') }} - {{ \Carbon\Carbon::parse($shift->end_time)->format('H:i') }})
                    @else
                    -
                    @endif
                </p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-[#2a684f]">Judul</p>
                <p class="mt-1 text-sm font-semibold text-[#1f4d3d]">{{ $report->title }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-[#2a684f]">Waktu Kirim</p>
                <p class="mt-1 text-sm text-[#1f4d3d]">{{ $report->submitted_at?->format('d M Y, H:i') ?? '-' }}</p>
            </div>
        </div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        @foreach($groups as $type => $meta)
        @php $items = $report->items->where('type', $type)->sortBy('sort_order')->values(); @endphp
        @if($items->isNotEmpty())
        <div class="rounded-2xl border border-[#dfeee1] bg-white p-5 shadow-sm">
            <h3 class="flex items-center gap-2 text-sm font-bold text-[#1f4d3d]">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-{{ $meta['color'] }}-50 text-{{ $meta['color'] }}-600"><i class="fa-solid {{ $meta['icon'] }} text-xs"></i></span>
                {{ $meta['label'] }}
            </h3>
            <ol class="mt-3 space-y-2 list-decimal list-inside text-sm text-slate-700">
                @foreach($items as $item)
                <li>{{ $item->content }}</li>
                @endforeach
            </ol>
        </div>
        @endif
        @endforeach
    </div>

    @if($report->photos->isNotEmpty())
    <div class="mt-6 rounded-2xl border border-[#dfeee1] bg-white p-5 shadow-sm">
        <h3 class="flex items-center gap-2 text-sm font-bold text-[#1f4d3d]">
            <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-[#edf5ee] text-[#1f4d3d]"><i class="fa-solid fa-images text-xs"></i></span>
            Foto Lampiran
        </h3>
        <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            @foreach($report->photos as $photo)
            <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($photo->file_path) }}" target="_blank" class="group block overflow-hidden rounded-xl border border-[#dfeee1]">
                <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($photo->file_path) }}" alt="Foto laporan" class="h-32 w-full object-cover transition group-hover:scale-105">
            </a>
            @endforeach
        </div>
    </div>
    @endif

    <div class="mt-6 flex justify-end">
        <a href="{{ route('dailyreport.admin.index', request()->only(['mode','date','month','year','department_id','q','tab'])) }}">
            <x-shared::button variant="outline" icon="fa-solid fa-arrow-left">
                <span>Kembali</span>
            </x-shared::button>
        </a>
    </div>

</div>
@endsection