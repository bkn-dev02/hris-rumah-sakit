@extends('shared::layouts.app')

@section('title', 'Rincian Slip Gaji')

@section('content')
<div class="mx-auto max-w-5xl px-6 py-8">
    <div class="flex items-center gap-4">
        <a href="{{ route('salary.index', array_merge(['period' => $slip->period_month], request()->only(['department_id']))) }}" class="flex h-10 w-10 items-center justify-center rounded-full bg-[#1f4d3d] text-white">←</a>
        <div>
            <h1 class="text-xl font-bold text-[#1f4d3d]">Rincian Gaji {{ $slip->period_month }}</h1>
            <p class="text-sm text-slate-500">{{ $slip->employee?->name }} · {{ $slip->employee?->employee_number }}</p>
        </div>
        <span class="ml-auto rounded-full px-3 py-1.5 text-xs font-semibold {{ $slip->status === 'published' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
            {{ $slip->status === 'published' ? 'Diterbitkan' : 'Draft' }}
        </span>
    </div>

    @if(session('success'))
    <div class="mt-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ session('success') }}</div>
    @endif
    @if($errors->any())
    <div class="mt-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <ul class="list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
    @endif

    <section class="mt-6 rounded-2xl border border-[#dfeee1] bg-white p-5 shadow-sm">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-sm font-bold uppercase tracking-wide text-[#2a684f]">Gaji Pokok</h2>
                <p class="mt-1 text-lg font-bold text-slate-800">Rp {{ number_format((float) $slip->base_salary, 2, ',', '.') }}</p>
            </div>
            @if($slip->status === 'draft' && auth()->user()->hasPermission('salary.manage'))
            <form method="POST" action="{{ route('salary.drafts.store', [$slip->employee_id, $slip->period_month]) }}">
                @csrf
                @if(request()->filled('department_id'))<input type="hidden" name="department_id" value="{{ request('department_id') }}">@endif
                <button class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-emerald-700 hover:text-white cursor-pointer"><i class="fas fa-sync-alt mr-2"></i> Sinkronkan ulang tunjangan & lembur</button>
            </form>
            @endif
        </div>

        @foreach([
        'allowance' => ['Tunjangan', 'text-emerald-700', 'bg-emerald-50'],
        'overtime' => ['Lembur disetujui', 'text-sky-700', 'bg-sky-50'],
        'deduction' => ['Pemotongan', 'text-rose-700', 'bg-rose-50'],
        ] as $type => [$label, $textClass, $badgeClass])
        @php $items = $slip->items->where('item_type', $type); @endphp
        <div class="mt-6 border-t border-slate-100 pt-5">
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-bold text-slate-800">{{ $label }}</h3>
                <span class="text-sm font-semibold {{ $textClass }}">
                    Rp {{ number_format((float) $items->sum('amount'), 2, ',', '.') }}
                </span>
            </div>
            <div class="mt-3 divide-y divide-slate-100">
                @forelse($items as $item)
                <div class="flex items-start justify-between gap-4 py-3">
                    <div>
                        <p class="text-sm font-medium text-slate-800">{{ $item->name }}</p>
                        @if($item->source_date)<p class="text-xs text-slate-500">{{ $item->source_date->format('d-m-Y') }}</p>@endif
                        @if($item->note)<p class="mt-1 whitespace-pre-line text-xs text-slate-500">{{ $item->note }}</p>@endif
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="text-sm font-semibold text-slate-700">Rp {{ number_format((float) $item->amount, 2, ',', '.') }}</span>
                        @if($type === 'deduction' && $slip->status === 'draft' && auth()->user()->hasPermission('salary.manage'))
                        <form method="POST" action="{{ route('salary.slips.deductions.remove', [$slip->id, $item->id]) }}">
                            @csrf @method('DELETE')
                            <button class="text-xs font-medium text-rose-600">Hapus</button>
                        </form>
                        @endif
                    </div>
                </div>
                @empty
                <p class="py-3 text-sm text-slate-400">Tidak ada item.</p>
                @endforelse
            </div>
        </div>
        @endforeach

        @if($slip->status === 'draft' && auth()->user()->hasPermission('salary.manage'))
        <form method="POST" action="{{ route('salary.slips.deductions.store', $slip->id) }}" class="mt-6 rounded-xl bg-[#edf5ee] p-4">
            @csrf
            <h3 class="text-sm font-bold text-[#1f4d3d]">Tambah Pemotongan</h3>
            <div class="mt-3 grid gap-3 md:grid-cols-3">
                <select name="deduction_type_id" required class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
                    <option value="">Pilih jenis</option>
                    @foreach($deductionTypes as $type)
                    <option value="{{ $type->id }}">{{ $type->name }}</option>
                    @endforeach
                </select>
                <input type="number" name="amount" min="0.01" step="0.01" required placeholder="Nominal (Rp)" class="rounded-lg border border-slate-200 px-3 py-2 text-sm">
                <input type="text" name="note" required maxlength="2000" placeholder="Catatan/alasan wajib" class="rounded-lg border border-slate-200 px-3 py-2 text-sm">
            </div>
            <button @disabled($deductionTypes->isEmpty()) class="mt-3 rounded-lg bg-[#1f4d3d] px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">Tambah item</button>
        </form>
        @endif

        @if($slip->adjustments->isNotEmpty())
        <div class="mt-6 border-t border-slate-100 pt-5">
            <h3 class="text-sm font-bold text-slate-800">Koreksi Tercatat</h3>
            @foreach($slip->adjustments as $adjustment)
            <div class="mt-2 flex justify-between gap-4 text-sm">
                <span class="text-slate-600">{{ $adjustment->note }}</span>
                <span class="font-semibold {{ $adjustment->amount < 0 ? 'text-rose-700' : 'text-emerald-700' }}">Rp {{ number_format((float) $adjustment->amount, 2, ',', '.') }}</span>
            </div>
            @endforeach
        </div>
        @endif

        <div class="mt-6 border-t-2 border-[#dfeee1] pt-5">
            <div class="flex justify-between gap-4">
                <span class="text-base font-bold text-[#1f4d3d]">Total diterima</span>
                <span class="text-xl font-bold text-[#1f4d3d]">Rp {{ number_format($slip->total, 2, ',', '.') }}</span>
            </div>
        </div>
    </section>

    @if($slip->status === 'published' && auth()->user()->hasPermission('salary.manage'))
    <form method="POST" action="{{ route('salary.slips.adjustments.store', $slip->id) }}" class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-5">
        @csrf
        <h2 class="text-sm font-bold text-amber-900">Catat Koreksi Slip Terbit</h2>
        <p class="mt-1 text-xs text-amber-800">Gunakan nominal positif untuk menambah dan negatif untuk mengurangi. Slip asli tidak diubah; koreksi disimpan sebagai item baru.</p>
        <div class="mt-3 grid gap-3 md:grid-cols-[1fr_2fr_auto]">
            <input type="number" name="amount" step="0.01" required placeholder="Nominal koreksi (+/-)" class="rounded-lg border border-amber-200 px-3 py-2 text-sm">
            <input type="text" name="note" required maxlength="2000" placeholder="Catatan koreksi wajib" class="rounded-lg border border-amber-200 px-3 py-2 text-sm">
            <button class="rounded-lg bg-amber-700 px-4 py-2 text-sm font-semibold text-white">Simpan koreksi</button>
        </div>
    </form>
    @endif

    @if($slip->status === 'draft' && auth()->user()->hasPermission('salary.publish'))
    <form method="POST" action="{{ route('salary.slips.publish', $slip->id) }}" class="mt-5 flex justify-end">
        @csrf
        <button class="rounded-xl bg-emerald-700 px-5 py-3 text-sm font-bold text-white" onclick="return confirm('Terbitkan slip gaji ini? Pegawai akan dapat melihat rincian gajinya.')">Terbitkan slip gaji</button>
    </form>
    @endif
</div>
@endsection