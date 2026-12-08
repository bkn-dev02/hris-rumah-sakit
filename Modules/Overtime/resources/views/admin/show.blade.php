@extends('shared::layouts.app')

@section('title', 'Detail Pengajuan Lembur')

@section('content')
<div class="mx-auto max-w-5xl px-4 py-6 sm:px-6 sm:py-8">
    <a href="{{ route('overtime.index', ['month' => $overtime->period_month]) }}" class="mb-5 inline-flex items-center gap-2 text-sm text-slate-500 hover:text-[#1f4d3d]">
        <i class="fa-solid fa-arrow-left"></i> Kembali ke daftar
    </a>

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

    @php
        $statusLabels = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'expired' => 'Kadaluarsa'];
        $status = $overtime->status;
    @endphp
    <div class="overflow-hidden rounded-2xl border border-[#dfeee1] bg-white shadow-sm">
        <div class="flex flex-col gap-4 bg-gradient-to-r from-[#173f34] to-[#2a684f] px-5 py-5 text-white sm:flex-row sm:items-center sm:justify-between sm:px-7">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-white/70">Pengajuan lembur</p>
                <h1 class="mt-1 text-xl font-bold">{{ $overtime->employee?->name ?? 'Pegawai tidak tersedia' }}</h1>
                <p class="mt-1 text-sm text-white/80">{{ $overtime->employee?->currentPosition()?->name ?? '-' }}</p>
            </div>
            <span class="inline-flex w-fit rounded-full bg-white/15 px-3 py-1.5 text-sm font-semibold">{{ $statusLabels[$status] ?? $status }}</span>
        </div>

        <div class="grid gap-6 p-5 sm:grid-cols-2 sm:p-7">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Tanggal lembur</p>
                <p class="mt-1 text-sm font-medium text-slate-800">{{ $overtime->overtime_date->translatedFormat('l, d F Y') }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Waktu</p>
                <p class="mt-1 text-sm font-medium text-slate-800">{{ substr($overtime->start_time, 0, 5) }} – {{ substr($overtime->end_time, 0, 5) }} ({{ $overtime->duration_minutes }} menit)</p>
            </div>
            <div class="sm:col-span-2">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Alasan klaim</p>
                <p class="mt-1 whitespace-pre-line text-sm leading-6 text-slate-700">{{ $overtime->reason }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Batas pengajuan</p>
                <p class="mt-1 text-sm text-slate-700">{{ $overtime->expires_at?->translatedFormat('d F Y, H:i:s') ?? '-' }}</p>
            </div>
            @if ($status === 'approved')
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Nominal disetujui</p>
                <p class="mt-1 text-lg font-bold text-emerald-700">Rp {{ number_format((float) $overtime->approved_amount, 2, ',', '.') }}</p>
            </div>
            @endif
            @if ($status === 'rejected')
            <div class="sm:col-span-2">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Catatan penolakan</p>
                <p class="mt-1 whitespace-pre-line text-sm text-rose-700">{{ $overtime->reject_note }}</p>
            </div>
            @endif
        </div>
    </div>

    <section class="mt-5 rounded-2xl border border-[#dfeee1] bg-white p-5 shadow-sm sm:p-7">
        <h2 class="text-sm font-semibold text-[#173f34]">Bukti foto ({{ $overtime->attachments->count() }})</h2>
        <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
            @foreach ($overtime->attachments as $attachment)
            @php
                $fileUrl = \Illuminate\Support\Facades\URL::to(\Illuminate\Support\Facades\Storage::disk('public')->url($attachment->file_path));
            @endphp
            <a href="{{ $fileUrl }}" target="_blank" rel="noopener" class="group overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
                <img src="{{ $fileUrl }}" alt="Bukti lembur {{ $loop->iteration }}" class="h-40 w-full object-cover transition group-hover:scale-105">
                <span class="block truncate px-3 py-2 text-xs text-slate-600">{{ $attachment->file_name }}</span>
            </a>
            @endforeach
        </div>
    </section>

    @if ($overtime->canBeProcessed())
    <div class="mt-5 flex flex-wrap gap-3">
        <button type="button" onclick="document.getElementById('approve-modal').showModal()"
            class="rounded-xl bg-emerald-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800">
            <i class="fa-solid fa-check mr-1"></i> Setujui
        </button>
        <button type="button" onclick="document.getElementById('reject-modal').showModal()"
            class="rounded-xl border border-rose-200 bg-white px-5 py-2.5 text-sm font-semibold text-rose-700 hover:bg-rose-50">
            <i class="fa-solid fa-xmark mr-1"></i> Tolak
        </button>
    </div>

    <dialog id="approve-modal" class="w-[calc(100%-2rem)] max-w-md rounded-2xl p-0 shadow-xl backdrop:bg-slate-900/50">
        <form method="POST" action="{{ route('overtime.approve', $overtime->id) }}" class="p-6">
            @csrf
            <h2 class="text-lg font-bold text-slate-800">Setujui pengajuan lembur</h2>
            <p class="mt-1 text-sm text-slate-500">Masukkan nominal yang akan disetujui.</p>
            <label for="approved-amount" class="mt-5 block text-sm font-medium text-slate-700">Nominal (Rp)</label>
            <input id="approved-amount" name="amount" type="number" min="0.01" step="0.01" required value="{{ old('amount') }}"
                class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm focus:border-emerald-600 focus:ring-emerald-600">
            <div class="mt-5 flex justify-end gap-2">
                <button type="button" onclick="this.closest('dialog').close()" class="rounded-xl border border-slate-200 px-4 py-2 text-sm text-slate-600">Batal</button>
                <button id="approve-submit" type="submit" disabled class="rounded-xl bg-emerald-700 px-4 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-40">Simpan</button>
            </div>
        </form>
    </dialog>

    <dialog id="reject-modal" class="w-[calc(100%-2rem)] max-w-md rounded-2xl p-0 shadow-xl backdrop:bg-slate-900/50">
        <form method="POST" action="{{ route('overtime.reject', $overtime->id) }}" class="p-6">
            @csrf
            <h2 class="text-lg font-bold text-slate-800">Tolak pengajuan lembur</h2>
            <label for="reject-note" class="mt-4 block text-sm font-medium text-slate-700">Catatan penolakan</label>
            <textarea id="reject-note" name="reject_note" required rows="4" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm">{{ old('reject_note') }}</textarea>
            <div class="mt-5 flex justify-end gap-2">
                <button type="button" onclick="this.closest('dialog').close()" class="rounded-xl border border-slate-200 px-4 py-2 text-sm text-slate-600">Batal</button>
                <button type="submit" class="rounded-xl bg-rose-700 px-4 py-2 text-sm font-semibold text-white">Simpan penolakan</button>
            </div>
        </form>
    </dialog>
    @endif
</div>

@if ($overtime->canBeProcessed())
@push('scripts')
<script>
    const amountInput = document.getElementById('approved-amount');
    const approveButton = document.getElementById('approve-submit');
    const updateApproveButton = () => {
        approveButton.disabled = !amountInput.value || Number(amountInput.value) <= 0;
    };
    amountInput.addEventListener('input', updateApproveButton);
    updateApproveButton();
</script>
@endpush
@endif
@endsection
