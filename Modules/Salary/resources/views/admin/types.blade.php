@extends('shared::layouts.app')

@section('title', 'Master Komponen Gaji')

@section('content')
<div class="mx-auto max-w-6xl px-6 py-8">
    <div class="flex items-center justify-between gap-4">
        <div>
            <a href="{{ route('salary.index') }}" class="text-sm font-medium text-[#2a684f] hover:underline">← Kembali ke manajemen gaji</a>
            <h1 class="mt-2 text-xl font-bold text-[#1f4d3d]">Master Komponen Gaji</h1>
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
            <h2 class="text-base font-bold text-[#1f4d3d]">Jenis Tunjangan</h2>
            <form method="POST" action="{{ route('salary.allowance-types.store') }}" class="mt-4 grid gap-3 sm:grid-cols-[1fr_2fr_auto]">
                @csrf
                <input name="code" value="{{ old('code') }}" required maxlength="60" placeholder="kode-tunjangan" class="rounded-xl border border-slate-200 px-3 py-2 text-sm">
                <input name="name" value="{{ old('name') }}" required maxlength="120" placeholder="Nama tunjangan" class="rounded-xl border border-slate-200 px-3 py-2 text-sm">
                <button class="rounded-xl bg-[#1f4d3d] px-4 py-2 text-sm font-semibold text-white">Tambah</button>
            </form>
            <div class="mt-5 divide-y divide-slate-100">
                @forelse($allowanceTypes as $type)
                <div class="flex items-center justify-between gap-3 py-3">
                    <div>
                        <p class="text-sm font-semibold text-slate-800">{{ $type->name }}</p>
                        <p class="text-xs text-slate-500">{{ $type->code }} · {{ $type->is_active ? 'Aktif' : 'Nonaktif' }}</p>
                    </div>
                    <form method="POST" action="{{ route('salary.allowance-types.toggle', $type->id) }}">
                        @csrf @method('PATCH')
                        <button class="text-xs font-semibold {{ $type->is_active ? 'text-rose-600' : 'text-emerald-700' }}">{{ $type->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                    </form>
                </div>
                @empty
                <p class="py-5 text-sm text-slate-500">Belum ada jenis tunjangan.</p>
                @endforelse
            </div>
        </section>

        <section class="rounded-2xl border border-[#dfeee1] bg-white p-5 shadow-sm">
            <h2 class="text-base font-bold text-[#1f4d3d]">Jenis Pemotongan</h2>
            <form method="POST" action="{{ route('salary.deduction-types.store') }}" class="mt-4 grid gap-3 sm:grid-cols-[1fr_2fr_auto]">
                @csrf
                <input name="code" value="{{ old('code') }}" required maxlength="60" placeholder="kode-potongan" class="rounded-xl border border-slate-200 px-3 py-2 text-sm">
                <input name="name" value="{{ old('name') }}" required maxlength="120" placeholder="Nama pemotongan" class="rounded-xl border border-slate-200 px-3 py-2 text-sm">
                <button class="rounded-xl bg-[#1f4d3d] px-4 py-2 text-sm font-semibold text-white">Tambah</button>
            </form>
            <div class="mt-5 divide-y divide-slate-100">
                @forelse($deductionTypes as $type)
                <div class="flex items-center justify-between gap-3 py-3">
                    <div>
                        <p class="text-sm font-semibold text-slate-800">{{ $type->name }}</p>
                        <p class="text-xs text-slate-500">{{ $type->code }} · {{ $type->is_active ? 'Aktif' : 'Nonaktif' }}</p>
                    </div>
                    <form method="POST" action="{{ route('salary.deduction-types.toggle', $type->id) }}">
                        @csrf @method('PATCH')
                        <button class="text-xs font-semibold {{ $type->is_active ? 'text-rose-600' : 'text-emerald-700' }}">{{ $type->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                    </form>
                </div>
                @empty
                <p class="py-5 text-sm text-slate-500">Belum ada jenis pemotongan.</p>
                @endforelse
            </div>
        </section>
    </div>
</div>
@endsection
