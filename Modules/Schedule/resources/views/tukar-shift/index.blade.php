@extends('shared::layouts.app')

@section('title', 'Tukar Shift')

@section('content')
@php
    $statusLabels = [
        'pending_peer' => 'Menunggu Rekan',
        'pending_hrd' => 'Menunggu HRD',
        'approved' => 'Disetujui',
        'rejected_peer' => 'Ditolak Rekan',
        'rejected_hrd' => 'Ditolak HRD',
        'cancelled' => 'Dibatalkan',
        'expired' => 'Kedaluwarsa',
    ];
    $shiftLabel = function ($cell) {
        if (($cell['type'] ?? null) === 'libur') {
            return 'Libur';
        }

        return $cell['shift']?->name ?? 'Kerja';
    };
@endphp
<div class="max-w-7xl mx-auto px-6 py-8">
    <div class="bg-gradient-to-r from-[#173f34] to-[#2a684f] rounded-t-2xl px-6 py-4 flex items-center justify-between flex-wrap gap-3 shadow-md">
        <div class="flex items-center gap-3">
            <i class="fas fa-arrow-right-arrow-left text-[#dfeee1]"></i>
            <h1 class="text-[#dfeee1] font-semibold text-lg">Tukar Shift</h1>
        </div>

        <form method="GET" action="{{ route('schedule.tukar-shift.index') }}" class="flex items-center gap-3 flex-wrap">
            <select name="status" onchange="this.form.submit()" class="rounded-lg border-0 bg-[#173f34] text-[#edf5ee] py-2 px-3 shadow-sm focus:ring-2 focus:ring-[#dfeee1]">
                <option value="" class="bg-white text-slate-800">Semua Status</option>
                @foreach($statusLabels as $value => $label)
                <option value="{{ $value }}" class="bg-white text-slate-800" {{ ($filters['status'] ?? null) === $value ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            <input type="month" name="month" value="{{ $filters['month'] ?? '' }}" onchange="this.form.submit()" class="rounded-lg border-0 bg-[#173f34] text-[#edf5ee] py-2 px-3 shadow-sm focus:ring-2 focus:ring-[#dfeee1]">
            <select name="department_id" onchange="this.form.submit()" class="rounded-lg border-0 bg-[#173f34] text-[#edf5ee] py-2 px-3 shadow-sm focus:ring-2 focus:ring-[#dfeee1]">
                <option value="" class="bg-white text-slate-800">Semua Departemen</option>
                @foreach($departments as $department)
                <option value="{{ $department->id }}" class="bg-white text-slate-800" {{ (int) ($filters['department_id'] ?? 0) === $department->id ? 'selected' : '' }}>{{ $department->name }}</option>
                @endforeach
            </select>
        </form>
    </div>

    <div class="rounded-b-2xl bg-white p-6 shadow-md">
        @if(session('success'))
        <div class="mb-4 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ session('success') }}</div>
        @endif
        @if(session('error'))
        <div class="mb-4 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-700">{{ session('error') }}</div>
        @endif

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-slate-400">
                        <th class="py-3 pr-4">Pemohon</th>
                        <th class="py-3 pr-4">Rekan</th>
                        <th class="py-3 pr-4">Hari Tujuan</th>
                        <th class="py-3 pr-4">Hari Pengganti</th>
                        <th class="py-3 pr-4">Status</th>
                        <th class="py-3">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($requests as $swap)
                    <tr class="border-b border-slate-50 align-top">
                        <td class="py-3 pr-4">
                            <p class="font-medium text-slate-800">{{ $swap->requester?->name }}</p>
                            <p class="text-xs text-slate-400">{{ $swap->requester?->currentPosition()?->name }} · Level {{ $swap->requester?->currentPosition()?->level }} · {{ $swap->requester?->currentDepartment()?->name }}</p>
                        </td>
                        <td class="py-3 pr-4">
                            <p class="font-medium text-slate-800">{{ $swap->peer?->name }}</p>
                            <p class="text-xs text-slate-400">{{ $swap->peer?->currentPosition()?->name }} · Level {{ $swap->peer?->currentPosition()?->level }} · {{ $swap->peer?->currentDepartment()?->name }}</p>
                        </td>
                        <td class="py-3 pr-4">
                            <p class="font-medium text-slate-700">{{ $swap->target_date->locale('id')->translatedFormat('l, d F Y') }}</p>
                            <p class="text-xs text-slate-500">Pemohon: {{ $shiftLabel($changes[$swap->id]['requester']['target']['from']) }} → {{ $shiftLabel($changes[$swap->id]['requester']['target']['to']) }}</p>
                            <p class="text-xs text-slate-500">Rekan: {{ $shiftLabel($changes[$swap->id]['peer']['target']['from']) }} → {{ $shiftLabel($changes[$swap->id]['peer']['target']['to']) }}</p>
                        </td>
                        <td class="py-3 pr-4">
                            @if($swap->type === 'same_day')
                            <p class="font-medium text-slate-700">Satu hari ({{ $swap->target_date->locale('id')->translatedFormat('l, d F Y') }})</p>
                            <p class="text-xs text-slate-500">Shift ditukar pada tanggal yang sama.</p>
                            @else
                            <p class="font-medium text-slate-700">{{ $swap->replacement_date?->locale('id')->translatedFormat('l, d F Y') }}</p>
                            <p class="text-xs text-slate-500">Pemohon: {{ $shiftLabel($changes[$swap->id]['requester']['replacement']['from']) }} → {{ $shiftLabel($changes[$swap->id]['requester']['replacement']['to']) }}</p>
                            <p class="text-xs text-slate-500">Rekan: {{ $shiftLabel($changes[$swap->id]['peer']['replacement']['from']) }} → {{ $shiftLabel($changes[$swap->id]['peer']['replacement']['to']) }}</p>
                            @endif
                            @if($swap->reason)
                            <p class="mt-1 text-xs text-slate-400">Alasan: {{ $swap->reason }}</p>
                            @endif
                            @if($swap->peer_rejection_reason)
                            <p class="mt-1 text-xs text-rose-600">Ditolak rekan: {{ $swap->peer_rejection_reason }}</p>
                            @endif
                            @if($swap->hrd_rejection_reason)
                            <p class="mt-1 text-xs text-rose-600">Ditolak HRD: {{ $swap->hrd_rejection_reason }}</p>
                            @endif
                            @if($swap->processor)
                            <p class="mt-1 text-xs text-slate-400">Diproses {{ $swap->processor->name ?? $swap->processor->username }} · {{ $swap->approved_at?->format('d M Y H:i') }}</p>
                            @endif
                        </td>
                        <td class="py-3 pr-4">
                            <span class="rounded-full px-3 py-1 text-xs font-medium {{ $swap->status === 'approved' ? 'bg-emerald-50 text-emerald-700' : (str_starts_with($swap->status, 'rejected') || $swap->status === 'cancelled' || $swap->status === 'expired' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700') }}">
                                {{ $statusLabels[$swap->status] ?? $swap->status }}
                            </span>
                            <p class="mt-1 text-xs text-slate-400">{{ $swap->type === 'same_day' ? 'Tukar Shift Satu Hari' : 'Tukar Shift Lintas Hari' }}</p>
                        </td>
                        <td class="py-3">
                            @if($swap->isPendingHrd())
                            <form method="POST" action="{{ route('schedule.tukar-shift.approve', $swap) }}">
                                @csrf
                                <button type="submit" class="rounded-lg bg-[#1f4d3d] px-3 py-1.5 text-sm font-medium text-[#edf5ee] hover:bg-[#2a684f]">Setujui</button>
                            </form>
                            <form method="POST" action="{{ route('schedule.tukar-shift.reject', $swap) }}" class="mt-2 flex flex-wrap items-center gap-2">
                                @csrf
                                <input type="text" name="rejection_reason" required maxlength="500" placeholder="Alasan penolakan" class="rounded-lg border border-slate-200 px-2 py-1.5 text-sm focus:border-rose-300 focus:outline-none">
                                <button type="submit" class="rounded-lg border border-rose-200 px-3 py-1.5 text-sm font-medium text-rose-600 hover:bg-rose-50">Tolak</button>
                            </form>
                            @else
                            <span class="text-xs text-slate-400">Sudah diproses / menunggu rekan</span>
                            @endif
                        </td>
                    </tr>
                    @if(!empty($comparisons[$swap->id]))
                    <tr class="border-b border-slate-50">
                        <td colspan="6" class="py-3 pr-4">
                            <div class="grid gap-4 md:grid-cols-2">
                                @foreach($comparisons[$swap->id]['dates'] as $comparison)
                                <div class="rounded-xl bg-slate-50 p-3 text-xs text-slate-600">
                                    <p class="mb-2 font-semibold text-slate-700">{{ \Carbon\Carbon::parse($comparison['date'])->locale('id')->translatedFormat('l, d F Y') }} — {{ $comparisons[$swap->id]['department_name'] }}</p>
                                    @foreach(['before' => 'Sebelum', 'after' => 'Sesudah'] as $key => $label)
                                    <p class="mt-1 font-medium text-slate-700">{{ $label }}:</p>
                                    @forelse($comparison[$key]['shifts'] as $shiftRow)
                                    <p class="ml-2">{{ $shiftRow['name'] ?? 'Tanpa shift' }} ({{ $shiftRow['count'] }}): {{ implode(', ', $shiftRow['names']) }}</p>
                                    @empty
                                    <p class="ml-2 text-slate-400">Tidak ada yang bertugas.</p>
                                    @endforelse
                                    <p class="ml-2">Libur ({{ $comparison[$key]['libur_count'] }}): {{ implode(', ', $comparison[$key]['libur_names']) ?: '-' }}</p>
                                    @endforeach
                                </div>
                                @endforeach
                            </div>
                        </td>
                    </tr>
                    @endif
                    @if(!empty($restWarnings[$swap->id]))
                    <tr class="border-b border-slate-50">
                        <td colspan="6" class="py-3 pr-4">
                            <div class="rounded-xl bg-amber-50 px-4 py-3 text-xs text-amber-800">
                                <p class="mb-1 font-semibold">Peringatan Jeda Istirahat (informasi, tidak memblokir persetujuan)</p>
                                @foreach($restWarnings[$swap->id] as $warning)
                                <p>⚠ {{ $warning['message'] }}</p>
                                @endforeach
                            </div>
                        </td>
                    </tr>
                    @endif
                    @empty
                    <tr><td colspan="6" class="py-10 text-center text-slate-400">Tidak ada pengajuan tukar shift.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-5">
            {{ $requests->links() }}
        </div>
    </div>
</div>
@endsection
