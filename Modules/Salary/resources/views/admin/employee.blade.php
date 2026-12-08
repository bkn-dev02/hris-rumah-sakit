@extends('shared::layouts.app')

@section('title', 'Konfigurasi Gaji Pegawai')

@section('content')
<div class="mx-auto max-w-6xl px-6 py-8">
    <div class="flex items-center gap-4">
        <a href="{{ route('salary.index', request()->only(['period', 'department_id'])) }}" class="flex h-10 w-10 items-center justify-center rounded-full bg-[#1f4d3d] text-white">←</a>
        <div>
            <h1 class="text-xl font-bold text-[#1f4d3d]">{{ $employee->name }}</h1>
            <p class="text-sm text-slate-500">{{ $employee->employee_number }} · {{ $employee->currentPosition()?->name ?? '-' }}</p>
        </div>
    </div>

    @if(session('success'))
    <div class="mt-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ session('success') }}</div>
    @endif
    @if($errors->any())
    <div class="mt-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="rounded-2xl border border-[#dfeee1] bg-white p-5 shadow-sm">
            <h2 class="text-base font-bold text-[#1f4d3d]">Catat Gaji Pokok</h2>
            <p class="mt-1 text-xs text-slate-500">Konfigurasi awal berlaku bulan ini. Perubahan berikutnya berlaku mulai bulan depan. Catatan lama tidak ditimpa.</p>
            <form method="POST" action="{{ route('salary.base-salary.store', $employee->id) }}" class="mt-4 space-y-3">
                @csrf
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Nominal per bulan (Rp)</label>
                    <input type="number" name="amount" min="0.01" step="0.01" required value="{{ old('amount') }}" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Catatan (opsional)</label>
                    <textarea name="note" rows="2" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">{{ old('note') }}</textarea>
                </div>
                <button class="rounded-xl bg-[#1f4d3d] px-4 py-2.5 text-sm font-semibold text-white">Simpan histori gaji</button>
            </form>

            <h3 class="mt-7 border-t border-slate-100 pt-5 text-sm font-bold text-slate-800">Riwayat Gaji Pokok</h3>
            <div class="mt-3 divide-y divide-slate-100">
                @forelse($employee->salaryHistories as $history)
                <div class="py-3">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-sm font-semibold text-slate-800">Rp {{ number_format((float) $history->amount, 2, ',', '.') }}</p>
                        <span class="text-xs text-slate-500">Berlaku {{ $history->effective_from->format('d-m-Y') }}</span>
                    </div>
                    @if($history->note)<p class="mt-1 text-xs text-slate-500">{{ $history->note }}</p>@endif
                </div>
                @empty
                <p class="py-4 text-sm text-slate-500">Gaji pokok belum dikonfigurasi.</p>
                @endforelse
            </div>
        </section>

        <section class="rounded-2xl border border-[#dfeee1] bg-white p-5 shadow-sm">
            <h2 class="text-base font-bold text-[#1f4d3d]">Tunjangan Pegawai</h2>
            <p class="mt-1 text-xs text-slate-500">Pegawai dapat memiliki beberapa tunjangan. Konfigurasi awal berlaku bulan ini; perubahan berlaku bulan depan.</p>
            <form method="POST" action="{{ route('salary.allowances.store', $employee->id) }}" class="mt-4 space-y-3">
                @csrf
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Jenis tunjangan</label>
                    <select name="allowance_type_id" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">
                        <option value="">Pilih tunjangan</option>
                        @foreach($allowanceTypes as $type)
                        <option value="{{ $type->id }}" @selected(old('allowance_type_id') == $type->id)>{{ $type->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Nominal per bulan (Rp)</label>
                    <input type="number" name="amount" min="0.01" step="0.01" required value="{{ old('amount') }}" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Catatan (opsional)</label>
                    <input type="text" name="note" value="{{ old('note') }}" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                </div>
                <button @disabled($allowanceTypes->isEmpty()) class="rounded-xl bg-[#1f4d3d] px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-50">Simpan tunjangan</button>
            </form>

            <h3 class="mt-7 border-t border-slate-100 pt-5 text-sm font-bold text-slate-800">Tunjangan Aktif / Terjadwal</h3>
            <div class="mt-3 divide-y divide-slate-100">
                @forelse($allowanceState as $change)
                <div class="flex items-center justify-between gap-3 py-3">
                    <div>
                        <p class="text-sm font-semibold text-slate-800">{{ $change->allowanceType?->name ?? 'Jenis tunjangan tidak tersedia' }}</p>
                        <p class="text-xs text-slate-500">Rp {{ number_format((float) $change->amount, 2, ',', '.') }} · berlaku {{ $change->effective_from->format('d-m-Y') }}</p>
                    </div>
                    <form method="POST" action="{{ route('salary.allowances.remove', [$employee->id, $change->allowance_type_id]) }}">
                        @csrf
                        <button class="text-xs font-semibold text-rose-600">Hentikan bulan depan</button>
                    </form>
                </div>
                @empty
                <p class="py-4 text-sm text-slate-500">Belum ada tunjangan aktif.</p>
                @endforelse
            </div>

            <h3 class="mt-7 border-t border-slate-100 pt-5 text-sm font-bold text-slate-800">Riwayat Perubahan Tunjangan</h3>
            <div class="mt-3 divide-y divide-slate-100">
                @forelse($employee->salaryAllowanceChanges as $change)
                <div class="py-2 text-xs text-slate-600">
                    {{ $change->effective_from->format('d-m-Y') }} · {{ $change->allowanceType?->name ?? '-' }} ·
                    {{ $change->action === 'set' ? 'Rp '.number_format((float) $change->amount, 2, ',', '.') : 'Dihentikan' }}
                    @if($change->note) · {{ $change->note }} @endif
                </div>
                @empty
                <p class="py-4 text-sm text-slate-500">Belum ada riwayat tunjangan.</p>
                @endforelse
            </div>
        </section>
    </div>
</div>
@endsection
