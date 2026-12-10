@extends('shared::layouts.app')

@section('title', 'Terbitkan SP Manual')

@section('content')
<div class="mx-auto max-w-3xl px-6 py-8">
    <a href="{{ route('schedule.sp-candidates.index') }}" class="mb-4 inline-flex items-center gap-2 text-sm text-slate-500 hover:text-slate-700">
        <i class="fas fa-arrow-left"></i> Kembali ke SP Candidate
    </a>

    <div class="overflow-hidden rounded-2xl bg-white shadow-md">
        <div class="bg-gradient-to-r from-[#173f34] to-[#2a684f] px-6 py-4">
            <h1 class="text-lg font-semibold text-white">Terbitkan SP Manual</h1>
            <p class="mt-1 text-sm text-emerald-100">Gunakan untuk pelanggaran di luar kandidat absensi.</p>
        </div>

        <form method="POST" action="{{ route('schedule.sp-candidates.manual.store') }}" enctype="multipart/form-data" class="space-y-5 p-6">
            @csrf

            @if ($errors->any())
            <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
                <ul class="list-inside list-disc space-y-1">
                    @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
            @endif

            <div>
                <label for="employee_id" class="mb-1 block text-sm font-medium text-slate-700">Pegawai</label>
                <select id="employee_id" name="employee_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-2 focus:ring-emerald-100">
                    <option value="">Pilih pegawai</option>
                    @foreach ($employees as $employee)
                    <option value="{{ $employee['id'] }}" @selected(old('employee_id') == $employee['id'])>
                        {{ $employee['name'] }} — {{ $employee['department_name'] }}
                    </option>
                    @endforeach
                </select>
                @if ($employees->isEmpty())
                <p class="mt-1 text-xs text-amber-700">Tidak ada pegawai aktif dengan penempatan divisi.</p>
                @endif
            </div>

            <div>
                <label for="date" class="mb-1 block text-sm font-medium text-slate-700">Tanggal kejadian</label>
                <input id="date" type="date" name="date" required max="{{ now()->toDateString() }}" value="{{ old('date', now()->toDateString()) }}"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-2 focus:ring-emerald-100">
            </div>

            <div>
                <label for="violation_description" class="mb-1 block text-sm font-medium text-slate-700">Keterangan pelanggaran</label>
                <textarea id="violation_description" name="violation_description" required maxlength="3000" rows="4"
                    placeholder="Jelaskan pelanggaran yang menjadi dasar penerbitan SP."
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-2 focus:ring-emerald-100">{{ old('violation_description') }}</textarea>
            </div>

            <div>
                <label for="file" class="mb-1 block text-sm font-medium text-slate-700">File surat SP</label>
                <input id="file" type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" required
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-emerald-50 file:px-3 file:py-2 file:text-[#2a684f]">
                <p class="mt-1 text-xs text-slate-500">Unggah surat yang sudah disiapkan (PDF/JPG/PNG, maksimal 5 MB). Nomor SP akan mengikuti riwayat pegawai.</p>
            </div>

            <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                <a href="{{ route('schedule.sp-candidates.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50">Batal</a>
                <button type="submit" class="rounded-lg bg-[#2a684f] px-4 py-2 text-sm font-medium text-white transition hover:bg-[#173f34]">
                    Terbitkan SP
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
