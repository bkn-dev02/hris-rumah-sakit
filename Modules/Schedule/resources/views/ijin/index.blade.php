@extends('shared::layouts.app')

@section('title', 'Ijin / Tukar Jadwal')

@section('content')
<div class="max-w-7xl mx-auto px-6 py-8">
    <div class="bg-gradient-to-r from-[#173f34] to-[#2a684f] rounded-t-2xl px-6 py-4 flex items-center justify-between flex-wrap gap-3 shadow-md">
        <div class="flex items-center gap-3">
            <i class="fas fa-arrow-right-arrow-left text-[#dfeee1]"></i>
            <h1 class="text-[#dfeee1] font-semibold text-lg">Ijin / Tukar Jadwal</h1>
        </div>

        <form method="GET" action="{{ route('schedule.ijin.index') }}" class="flex items-center gap-3 flex-wrap">
            <select name="status" onchange="this.form.submit()" class="rounded-lg border-0 bg-[#173f34] text-[#edf5ee] py-2 px-3 shadow-sm focus:ring-2 focus:ring-[#dfeee1]">
                <option value="" class="bg-white text-slate-800">Semua Status</option>
                @foreach(['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'] as $value => $label)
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
                        <th class="py-3 pr-4">Pegawai</th>
                        <th class="py-3 pr-4">Hari Tujuan</th>
                        <th class="py-3 pr-4">Hari Pengganti</th>
                        <th class="py-3 pr-4">Alasan</th>
                        <th class="py-3 pr-4">Status</th>
                        <th class="py-3">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($requests as $ijin)
                    <tr class="border-b border-slate-50 align-top">
                        <td class="py-3 pr-4">
                            <p class="font-medium text-slate-800">{{ $ijin->employee?->name }}</p>
                            <p class="text-xs text-slate-400">{{ $ijin->employee?->currentDepartment()?->name }}</p>
                        </td>
                        <td class="py-3 pr-4">
                            <p class="font-medium text-slate-700">{{ $ijin->target_date->locale('id')->translatedFormat('l, d F Y') }}</p>
                            <p class="text-xs text-slate-500">Sekarang: {{ $ijin->targetSchedule?->shift?->name ?? 'Kerja' }} menjadi libur</p>
                            @if($ijin->isPending() && !empty($coverage[$ijin->id]['target']))
                            <p class="mt-1 text-xs text-slate-400">Departemen hari itu: {{ $coverage[$ijin->id]['target'] }}</p>
                            @endif
                        </td>
                        <td class="py-3 pr-4">
                            <p class="font-medium text-slate-700">{{ $ijin->replacement_date->locale('id')->translatedFormat('l, d F Y') }}</p>
                            <p class="text-xs text-slate-500">Sekarang: libur menjadi {{ $ijin->status === 'approved' ? 'masuk shift '.$ijin->replacementShift?->name : 'kerja (shift ditentukan saat approve)' }}</p>
                            @if($ijin->isPending() && !empty($coverage[$ijin->id]['replacement']))
                            <p class="mt-1 text-xs text-slate-400">Departemen hari itu: {{ $coverage[$ijin->id]['replacement'] }}</p>
                            @endif
                        </td>
                        <td class="py-3 pr-4 text-slate-600">{{ $ijin->reason ?? '-' }}
                            @if($ijin->status === 'rejected' && $ijin->rejection_reason)
                            <p class="mt-1 text-xs text-rose-600">Ditolak: {{ $ijin->rejection_reason }}</p>
                            @endif
                            @if($ijin->approver)
                            <p class="mt-1 text-xs text-slate-400">Oleh {{ $ijin->approver->name ?? $ijin->approver->username }} · {{ $ijin->approved_at?->format('d M Y H:i') }}</p>
                            @endif
                        </td>
                        <td class="py-3 pr-4">
                            <span class="rounded-full px-3 py-1 text-xs font-medium {{ $ijin->status === 'approved' ? 'bg-emerald-50 text-emerald-700' : ($ijin->status === 'rejected' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700') }}">
                                {{ ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'][$ijin->status] }}
                            </span>
                        </td>
                        <td class="py-3">
                            @if($ijin->isPending())
                            <form method="POST" action="{{ route('schedule.ijin.approve', $ijin) }}" class="flex flex-wrap items-center gap-2">
                                @csrf
                                <select name="replacement_shift_id" required class="rounded-lg border border-slate-200 px-2 py-1.5 text-sm focus:border-[#2a684f] focus:outline-none">
                                    @foreach($shifts as $shift)
                                    <option value="{{ $shift->id }}" {{ $ijin->targetSchedule?->shift_id === $shift->id ? 'selected' : '' }}>
                                        {{ $shift->name }} ({{ $shift->start_time->format('H:i') }}-{{ $shift->end_time->format('H:i') }})
                                    </option>
                                    @endforeach
                                </select>
                                <button type="submit" class="rounded-lg bg-[#1f4d3d] px-3 py-1.5 text-sm font-medium text-[#edf5ee] hover:bg-[#2a684f]">Setujui</button>
                            </form>
                            <form method="POST" action="{{ route('schedule.ijin.reject', $ijin) }}" class="mt-2 flex flex-wrap items-center gap-2">
                                @csrf
                                <input type="text" name="rejection_reason" required maxlength="500" placeholder="Alasan penolakan" class="rounded-lg border border-slate-200 px-2 py-1.5 text-sm focus:border-rose-300 focus:outline-none">
                                <button type="submit" class="rounded-lg border border-rose-200 px-3 py-1.5 text-sm font-medium text-rose-600 hover:bg-rose-50">Tolak</button>
                            </form>
                            @else
                            <span class="text-xs text-slate-400">Sudah diproses</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="py-10 text-center text-slate-400">Tidak ada pengajuan ijin.</td></tr>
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
