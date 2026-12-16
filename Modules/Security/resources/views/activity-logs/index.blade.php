@extends('shared::layouts.app')

@section('title', 'Log Activity')

@section('content')
<div class="max-w-7xl mx-auto px-6 py-8">

    <div class="flex items-center gap-4">
        <a href="{{ route('security.index') }}" class="border w-10 h-10 flex items-center justify-center rounded-full border-[#dfeee1] bg-[#1f4d3d] hover:bg-[#2a684f] transition duration-200 translate-x-0 hover:-translate-x-1">
            <i class="fa fa-arrow-left text-md text-[#edf5ee]"></i>
        </a>
        <h1 class="text-xl font-semibold text-[#1f4d3d]">Log Activity</h1>
    </div>

    <form method="GET" class="mt-6 flex flex-wrap items-end gap-3">
        <div>
            <label class="mb-1 block text-xs font-medium text-slate-500">Kategori</label>
            <select name="log_name" class="rounded-lg border border-slate-200 py-2 px-3 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-1 focus:ring-[#dfeee1]">
                <option value="">Semua</option>
                @foreach($logNames as $logName)
                <option value="{{ $logName }}" @selected(request('log_name') === $logName)>{{ $logName }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium text-slate-500">Kegiatan</label>
            <select name="event" class="rounded-lg border border-slate-200 py-2 px-3 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-1 focus:ring-[#dfeee1]">
                <option value="">Semua</option>
                @foreach($eventLabels as $eventValue => $eventLabel)
                <option value="{{ $eventValue }}" @selected(request('event') === $eventValue)>{{ $eventLabel }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium text-slate-500">Pengguna</label>
            <select name="causer_id" class="rounded-lg border border-slate-200 py-2 px-3 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-1 focus:ring-[#dfeee1]">
                <option value="">Semua</option>
                @foreach($users as $user)
                <option value="{{ $user->id }}" @selected((string) request('causer_id') === (string) $user->id)>{{ $user->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium text-slate-500">Keterangan</label>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari keterangan..." class="rounded-lg border border-slate-200 py-2 px-3 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-1 focus:ring-[#dfeee1]">
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium text-slate-500">Dari Tanggal</label>
            <input type="date" name="start_date" value="{{ request('start_date') }}" class="rounded-lg border border-slate-200 py-2 px-3 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-1 focus:ring-[#dfeee1]">
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium text-slate-500">Sampai Tanggal</label>
            <input type="date" name="end_date" value="{{ request('end_date') }}" class="rounded-lg border border-slate-200 py-2 px-3 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-1 focus:ring-[#dfeee1]">
        </div>
        <button type="submit" class="bg-[#1f4d3d] hover:bg-[#2a684f] text-white px-4 py-2 rounded-full text-sm font-medium transition duration-200">Filter</button>
        @if(request()->hasAny(['log_name', 'event', 'causer_id', 'search', 'start_date', 'end_date']))
        <a href="{{ route('security.activity-logs.index') }}" class="text-sm text-slate-500 hover:text-[#2a684f]">Reset</a>
        @endif
    </form>

    @if(! $hasDateFilter)
    <p class="mt-3 text-xs text-slate-400">Menampilkan semua aktivitas hari ini. Gunakan filter tanggal untuk mencari aktivitas di hari lain.</p>
    @endif

    <div class="mt-4 bg-white shadow-md p-4">
        <div class="border border-gray-200 rounded-md grid grid-cols-6 gap-4 p-4 text-gray-700 font-semibold text-sm">
            <span>Waktu</span>
            <span>Aktivitas</span>
            <span>Kategori</span>
            <span>Kegiatan</span>
            <span>Pengguna</span>
            <span>Detail</span>
        </div>

        @forelse($activityLogs as $log)
        <div class="border border-gray-200 rounded-md grid grid-cols-6 gap-4 p-4 items-center text-gray-700 text-sm">
            <span class="text-slate-500">{{ $log->created_at instanceof \DateTimeInterface ? $log->created_at->format('d M Y H:i:s') : $log->created_at }}</span>
            <span>
                <span class="font-medium text-slate-800">{{ $log->description }}</span>
                <span class="block text-xs text-slate-400">{{ $log->subject_type ? class_basename($log->subject_type).' #'.$log->subject_id : '-' }}</span>
            </span>
            <span class="text-slate-500">{{ $log->log_name }}</span>
            <span class="text-slate-500">{{ $eventLabels[$log->event] ?? $log->event }}</span>
            <span class="text-slate-500">{{ $log->causer?->name ?? 'Sistem' }}</span>
            <span class="text-slate-500">
                @if($log->properties)
                <span>{{ \Illuminate\Support\Str::limit($log->detailSummary(), 80) }}</span>
                @else
                -
                @endif
            </span>
        </div>
        @empty
        <div class="border border-gray-200 rounded-md p-10 text-center text-sm text-slate-400">Belum ada log activity.</div>
        @endforelse
    </div>

    @if($activityLogs instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
    <div class="mt-4">{{ $activityLogs->links() }}</div>
    @endif

</div>
@endsection
