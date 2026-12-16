@extends('shared::layouts.app')

@section('title', 'Jadwal Saya')

@section('content')
<div class="mx-auto max-w-5xl px-3 py-4 sm:px-6 sm:py-8">
    @if(session('success'))
    <div class="mb-4 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="mb-4 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-700">{{ session('error') }}</div>
    @endif
    <div class="flex flex-col gap-4 rounded-t-2xl bg-gradient-to-r from-[#173f34] to-[#2a684f] px-5 py-4 shadow-md sm:flex-row sm:items-center sm:justify-between sm:px-6">
        <div class="flex items-center gap-3">
            <i class="fas fa-calendar-days text-[#dfeee1]"></i>
            <div>
                <h1 class="font-semibold text-white">Jadwal Saya</h1>
                <p class="mt-1 text-xs text-[#dfeee1]">{{ $employee->name }}</p>
            </div>
        </div>
        <div class="flex items-center justify-between gap-3 sm:justify-end">
            <button type="button" id="ijin-open" class="rounded-xl border border-[#dfeee1]/40 px-3 py-2 text-sm font-medium text-[#edf5ee] hover:bg-white/10">
                <i class="fas fa-file-signature"></i> Ajukan Ijin
            </button>
            <a href="{{ route('schedule.monthly-grid.personal', ['year' => $monthDate->copy()->subMonth()->year, 'month' => $monthDate->copy()->subMonth()->month]) }}" class="text-white/80 transition hover:text-white" aria-label="Bulan sebelumnya">
                <i class="fas fa-chevron-left"></i>
            </a>
            <span class="min-w-[130px] text-center text-sm text-white">{{ $monthDate->translatedFormat('F Y') }}</span>
            <a href="{{ route('schedule.monthly-grid.personal', ['year' => $monthDate->copy()->addMonth()->year, 'month' => $monthDate->copy()->addMonth()->month]) }}" class="text-white/80 transition hover:text-white" aria-label="Bulan berikutnya">
                <i class="fas fa-chevron-right"></i>
            </a>
        </div>
    </div>

    <div class="overflow-x-auto rounded-b-2xl bg-white shadow-md">
        <div class="grid grid-cols-1 gap-3 p-4 sm:grid-cols-2">
            @forelse ($schedule as $entry)
            <div class="flex items-center justify-between rounded-xl border border-slate-100 px-4 py-3 {{ \Carbon\Carbon::parse($entry['date'])->isWeekend() ? 'bg-slate-50' : 'bg-white' }}">
                <div>
                    <p class="text-sm font-semibold text-slate-700">{{ \Carbon\Carbon::parse($entry['date'])->translatedFormat('l, d F') }}</p>
                    @if ($entry['is_libur'])
                    <p class="mt-1 text-xs font-medium text-slate-500">Hari libur</p>
                    @elseif ($entry['shift'])
                    <p class="mt-1 text-xs text-[#567564]">{{ $entry['shift']['name'] }} &middot; {{ $entry['shift']['start_time'] }} - {{ $entry['shift']['end_time'] }}</p>
                    @else
                    <p class="mt-1 text-xs text-slate-400">Belum diatur</p>
                    @endif
                </div>
                <div class="flex h-10 w-10 items-center justify-center rounded-xl {{ $entry['is_libur'] ? 'bg-slate-100 text-slate-500' : ($entry['shift'] ? 'bg-[#edf5ee] text-[#1f4d3d]' : 'bg-slate-50 text-slate-300') }}">
                    <i class="fas {{ $entry['is_libur'] ? 'fa-mug-hot' : ($entry['shift'] ? 'fa-clock' : 'fa-minus') }}"></i>
                </div>
            </div>
            @empty
            <div class="col-span-full p-10 text-center text-sm text-slate-400">Belum ada jadwal untuk bulan ini.</div>
            @endforelse
        </div>
    </div>

    <div class="mt-6 rounded-2xl bg-white p-5 shadow-md">
        <h2 class="font-semibold text-slate-800">Pengajuan Ijin Saya</h2>
        @forelse(($ijinRequests ?? collect()) as $ijin)
        <div class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-100 px-4 py-3">
            <div class="text-sm text-slate-700">
                <p>
                    <span class="font-medium">{{ $ijin->target_date->locale('id')->translatedFormat('l, d F Y') }}</span>
                    <i class="fas fa-arrow-right mx-1 text-slate-300"></i>
                    <span class="font-medium">{{ $ijin->replacement_date->locale('id')->translatedFormat('l, d F Y') }}</span>
                    @if($ijin->status === 'approved')
                    <span class="text-slate-500">(masuk shift {{ $ijin->replacementShift?->name ?? '-' }})</span>
                    @endif
                </p>
                @if($ijin->reason)
                <p class="mt-1 text-xs text-slate-500">{{ $ijin->reason }}</p>
                @endif
                @if($ijin->status === 'rejected' && $ijin->rejection_reason)
                <p class="mt-1 text-xs text-rose-600">Alasan penolakan: {{ $ijin->rejection_reason }}</p>
                @endif
            </div>
            <span class="rounded-full px-3 py-1 text-xs font-medium {{ $ijin->status === 'approved' ? 'bg-emerald-50 text-emerald-700' : ($ijin->status === 'rejected' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700') }}">
                {{ ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'][$ijin->status] }}
            </span>
        </div>
        @empty
        <p class="mt-3 text-sm text-slate-400">Belum ada pengajuan ijin.</p>
        @endforelse
    </div>
</div>

<div id="ijin-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 px-4">
    <form method="POST" action="{{ route('schedule.ijin.submit') }}" class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl">
        @csrf
        <h2 class="font-semibold text-slate-800">Pengajuan Ijin / Tukar Jadwal Libur</h2>
        <p class="mt-1 text-sm text-slate-500">Pilih satu hari kerja sebagai hari tujuan, dan satu hari libur setelah hari tujuan pada bulan yang sama sebagai penggantinya. Maksimal satu pengajuan aktif dalam sebulan dari tanggal tujuan.</p>

        <label class="mt-4 block text-sm font-medium text-slate-700" for="ijin-month">Bulan</label>
        <input type="month" id="ijin-month" value="{{ $monthDate->format('Y-m') }}" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-2 focus:ring-[#edf5ee]">

        <label class="mt-4 block text-sm font-medium text-slate-700" for="ijin-target">Hari Tujuan (sekarang jadwal kerja)</label>
        <select name="target_schedule_id" id="ijin-target" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-2 focus:ring-[#edf5ee]">
            <option value="">Memuat jadwal…</option>
        </select>

        <label class="mt-4 block text-sm font-medium text-slate-700" for="ijin-replacement">Hari Pengganti (sekarang jadwal libur)</label>
        <select name="replacement_schedule_id" id="ijin-replacement" required class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-2 focus:ring-[#edf5ee]">
            <option value="">Memuat jadwal…</option>
        </select>

        <label class="mt-4 block text-sm font-medium text-slate-700" for="ijin-reason">Alasan</label>
        <textarea name="reason" id="ijin-reason" rows="3" maxlength="500" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-2 focus:ring-[#edf5ee]"></textarea>
        @error('target_schedule_id')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        @error('replacement_schedule_id')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror

        <div class="mt-5 flex justify-end gap-3">
            <button type="button" id="ijin-close" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50">Batal</button>
            <button type="submit" class="rounded-xl bg-[#1f4d3d] px-5 py-2.5 text-sm font-medium text-[#edf5ee] hover:bg-[#2a684f]">Kirim Pengajuan</button>
        </div>
    </form>
</div>

<script>
    const ijinModal = document.getElementById('ijin-modal');

    let ijinLiburOptions = [];

    function fillOptions(select, items, emptyLabel) {
        select.innerHTML = '';
        const empty = document.createElement('option');
        empty.value = '';
        empty.textContent = items.length ? '— Pilih —' : emptyLabel;
        select.appendChild(empty);
        items.forEach(item => {
            const option = document.createElement('option');
            option.value = item.id;
            option.dataset.date = item.date;
            option.textContent = item.label;
            select.appendChild(option);
        });
    }

    function renderReplacementOptions() {
        const targetSelect = document.getElementById('ijin-target');
        const targetDate = targetSelect.selectedOptions[0]?.dataset.date ?? '';
        const eligible = ijinLiburOptions.filter(item => !targetDate || item.date > targetDate);
        fillOptions(document.getElementById('ijin-replacement'), eligible, 'Tidak ada jadwal libur setelah hari tujuan pada bulan ini');
    }

    function loadIjinOptions() {
        const value = document.getElementById('ijin-month').value;
        if (!value) return;
        const [year, month] = value.split('-');
        fetch('{{ route('schedule.ijin.options') }}?year=' + year + '&month=' + month, {
            headers: { 'Accept': 'application/json' },
        })
            .then(res => res.json())
            .then(data => {
                fillOptions(document.getElementById('ijin-target'), data.work, 'Tidak ada jadwal kerja pada bulan ini');
                ijinLiburOptions = data.libur;
                renderReplacementOptions();
            })
            .catch(() => {});
    }

    document.getElementById('ijin-open').addEventListener('click', function () {
        ijinModal.classList.remove('hidden');
        ijinModal.classList.add('flex');
        loadIjinOptions();
    });
    document.getElementById('ijin-close').addEventListener('click', function () {
        ijinModal.classList.add('hidden');
        ijinModal.classList.remove('flex');
    });
    document.getElementById('ijin-month').addEventListener('change', loadIjinOptions);
    document.getElementById('ijin-target').addEventListener('change', renderReplacementOptions);
</script>

@include('schedule::partials.change-notification-modal')
@include('schedule::partials.hrd-swap-pending-modal')
@endsection