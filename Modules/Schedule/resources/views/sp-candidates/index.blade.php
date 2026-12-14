@extends('shared::layouts.app')

@section('title', 'SP Candidate')

@section('content')
<div class="max-w-7xl mx-auto px-6 py-8">

    @if (session('role_error'))
    <div x-data="{ open: true }" x-show="open" x-cloak
        x-transition.opacity
        class="fixed inset-0 z-50 flex items-center justify-center bg-[#173f34]/60 p-4 backdrop-blur-sm"
        @keydown.escape.window="open = false">
        <div class="w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl" @click.outside="open = false">

            <div class="flex items-center gap-3 bg-gradient-to-r from-[#173f34] to-[#2a684f] px-5 py-4">
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-white/15">
                    <i class="fas fa-triangle-exclamation text-amber-300"></i>
                </div>
                <h3 class="text-base font-semibold text-white">Aksi Tidak Diizinkan</h3>
            </div>

            <div class="px-5 py-5">
                <p class="text-sm leading-relaxed text-slate-600">{{ session('role_error') }}</p>
            </div>

            <div class="flex justify-end border-t border-[#dfeee1] bg-[#f7faf9] px-5 py-3">
                <button type="button" @click="open = false"
                    class="rounded-lg bg-[#2a684f] px-5 py-2 text-sm font-medium text-white transition hover:bg-[#173f34]">
                    Mengerti
                </button>
            </div>
        </div>
    </div>
    @endif

    <div class="bg-gradient-to-r from-[#173f34] to-[#2a684f] rounded-t-2xl px-6 py-4 flex items-center gap-3 shadow-md">
        <i class="fas fa-triangle-exclamation text-amber-300"></i>
        <h1 class="text-white font-semibold text-lg">SP Candidate</h1>
    </div>

    <div class="bg-white rounded-b-2xl shadow-md">
        @if (session('success'))
        <div class="mx-4 mt-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
            {{ session('success') }}
        </div>
        @endif

        @if (auth()->user()->hasPermission('sp-letters.issue'))
        <div class="flex justify-end px-4 pt-4">
            <a href="{{ route('schedule.sp-candidates.manual.create') }}"
                class="inline-flex items-center gap-2 rounded-lg bg-[#2a684f] px-4 py-2 text-sm font-medium text-white transition hover:bg-[#173f34]">
                <i class="fas fa-file-circle-plus"></i> Terbitkan SP Manual
            </a>
        </div>
        @endif

        {{-- Tabs --}}
        <div class="flex gap-1 border-b border-slate-100 px-4">
            <a href="{{ route('schedule.sp-candidates.index', ['tab' => 'action']) }}"
                class="px-4 py-3 text-sm font-medium flex items-center gap-2 border-b-2 transition
                    {{ $tab === 'action' ? 'border-amber-500 text-amber-700' : 'border-transparent text-slate-400 hover:text-slate-600' }}">
                Perlu Tindakan
                @if ($counts['action'] > 0)
                <span class="text-xs px-2 py-0.5 rounded-full font-semibold {{ $tab === 'action' ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-500' }}">
                    {{ $counts['action'] }}
                </span>
                @endif
            </a>
            <a href="{{ route('schedule.sp-candidates.index', ['tab' => 'issued']) }}"
                class="px-4 py-3 text-sm font-medium flex items-center gap-2 border-b-2 transition
                    {{ $tab === 'issued' ? 'border-[#173f34] text-[#1f4d3d]' : 'border-transparent text-slate-400 hover:text-slate-600' }}">
                <i class="fas fa-file-signature text-xs"></i> SP Terbit
                <span class="text-xs text-slate-400">{{ $counts['issued'] }}</span>
            </a>
            <a href="{{ route('schedule.sp-candidates.index', ['tab' => 'cancelled']) }}"
                class="px-4 py-3 text-sm font-medium flex items-center gap-2 border-b-2 transition
                    {{ $tab === 'cancelled' ? 'border-slate-500 text-slate-600' : 'border-transparent text-slate-400 hover:text-slate-600' }}">
                <i class="fas fa-circle-xmark text-xs"></i> SP Dibatalkan
                <span class="text-xs text-slate-400">{{ $counts['cancelled'] }}</span>
            </a>
        </div>

        <div class="p-4">
            @if ($candidates->isEmpty())
            <div class="p-10 text-center text-slate-400">
                <i class="fas fa-circle-check text-3xl mb-3"></i>
                <p>
                    @if ($tab === 'action') Tidak ada yang perlu ditindak saat ini.
                    @elseif ($tab === 'issued') Belum ada SP yang diterbitkan.
                    @else Belum ada SP yang dibatalkan.
                    @endif
                </p>
            </div>
            @elseif ($tab === 'action')
            @php
            $needsInfo = $candidates->where('status', 'candidate');
            $needsDecision = $candidates->where('status', 'pending_decision');
            @endphp

            @if ($needsDecision->isNotEmpty())
            <div class="text-xs font-semibold text-violet-700 mb-2 flex items-center gap-2">
                <span class="w-1.5 h-1.5 rounded-full bg-violet-600"></span>
                MENUNGGU KEPUTUSAN ANDA <span class="w-1.5 h-1.5 rounded-full bg-violet-600"></span> {{ $needsDecision->count() }}
            </div>
            <div class="space-y-3 mb-5">
                @foreach ($needsDecision as $candidate)
                @php
                $name = $candidate->employee?->name ?? 'Pegawai (nonaktif)';
                $initials = collect(explode(' ', $name))->map(fn($w) => $w[0] ?? '')->take(2)->implode('');
                $position = $candidate->employee?->currentPosition()?->name ?? '-';
                $department = $candidate->department?->name ?? '-';
                $shift = $candidate->shift;
                $shiftLabel = null;
                if ($shift) {
                $shiftLabel = strtoupper($shift->name);
                if ($shift->start_time && $shift->end_time) {
                $start = \Carbon\Carbon::parse($shift->start_time)->format('H.i');
                $end = \Carbon\Carbon::parse($shift->end_time)->format('H.i');
                $shiftLabel .= " ({$start}-{$end})";
                }
                }
                @endphp

                <div class="grid grid-cols-1 items-center gap-3 rounded-xl border border-[#dfeee1] bg-white p-4 shadow-sm transition hover:shadow-md
                md:grid-cols-[minmax(0,1.2fr)_minmax(0,1.5fr)_auto] md:gap-5">

                    {{-- Kolom 1: avatar + nama + posisi - departemen --}}
                    <a href="{{ route('schedule.sp-candidates.show', $candidate->id) }}" class="flex min-w-0 items-center gap-3">
                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-[#173f34] to-[#2a684f] text-sm font-semibold text-white">
                            {{ $initials }}
                        </div>
                        <div class="min-w-0">
                            <div class="truncate text-sm font-semibold text-[#173f34]">{{ $name }}</div>
                            <div class="truncate text-xs text-slate-500">{{ $position }} - {{ $department }}</div>
                        </div>
                    </a>

                    {{-- Kolom 2: alasan menjadi kandidat SP --}}
                    <div class="min-w-0 md:border-l md:border-[#dfeee1] md:pl-5">
                        @if ($candidate->source === 'manual' && $candidate->violation_description)
                        <p class="line-clamp-2 text-sm text-slate-600">{{ $candidate->violation_description }}</p>
                        @else
                        <p class="text-sm text-slate-600">
                            Terlambat check-in pukul {{ $candidate->late_checkin_at?->format('H:i') ?? '-' }}
                        </p>
                        @endif
                        <p class="mt-0.5 text-xs text-slate-400">
                            {{ $candidate->date->translatedFormat('d M Y') }}
                            @if ($shiftLabel) · {{ $shiftLabel }} @endif
                        </p>
                    </div>

                    {{-- Kolom 3: aksi --}}
                    <div class="md:border-l md:border-[#dfeee1] md:pl-5">
                        @if (auth()->user()->hasPermission('sp-letters.issue'))
                        <div class="grid grid-cols-2 gap-2 md:w-[17rem]">
                            <form method="POST" action="{{ route('schedule.sp-candidates.decide', $candidate->id) }}">
                                @csrf
                                <input type="hidden" name="issue_sp" value="1">
                                <button class="h-9 w-full whitespace-nowrap rounded-lg bg-rose-600 px-3 text-xs font-medium text-white transition hover:bg-rose-700">
                                    Tetap Terbitkan SP
                                </button>
                            </form>
                            <form method="POST" action="{{ route('schedule.sp-candidates.decide', $candidate->id) }}">
                                @csrf
                                <input type="hidden" name="issue_sp" value="0">
                                <button class="h-9 w-full whitespace-nowrap rounded-lg border border-[#2a684f]/30 bg-white px-3 text-xs font-medium text-[#2a684f] transition hover:bg-[#dfeee1]">
                                    Batalkan
                                </button>
                            </form>
                        </div>
                        @else
                        <a href="{{ route('schedule.sp-candidates.show', $candidate->id) }}"
                            class="whitespace-nowrap text-xs font-medium text-[#2a684f] hover:underline">
                            Lihat detail
                        </a>
                        @endif
                    </div>
                </div>
                @endforeach
            </div>
            @endif

            @if ($needsInfo->isNotEmpty())
            <div class="text-xs font-semibold text-amber-700 mb-2 flex items-center gap-2">
                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                BELUM ADA KABAR <span class="w-1.5 h-1.5 rounded-full bg-violet-600"></span> {{ $needsInfo->count() }}
            </div>
            <div class="space-y-2">
                @foreach ($needsInfo as $candidate)
                <a href="{{ route('schedule.sp-candidates.show', $candidate->id) }}"
                    class="flex items-center justify-between border border-amber-100 bg-amber-50/50 rounded-xl p-3 hover:shadow-sm transition">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 rounded-full bg-white flex items-center justify-center text-xs font-semibold text-slate-600">
                            {{ collect(explode(' ', $candidate->employee->name))->map(fn($w) => $w[0] ?? '')->take(2)->implode('') }}
                        </div>
                        <div>
                            <div class="font-medium text-slate-700 text-sm">{{ $candidate->employee->name }}</div>
                            <div class="text-xs text-slate-400">
                                {{ $candidate->department->name }} · {{ $candidate->date->translatedFormat('d M') }} · {{ $candidate->shift->name }}
                            </div>
                        </div>
                    </div>
                    <i class="fas fa-chevron-right text-slate-300 text-xs"></i>
                </a>
                @endforeach
            </div>
            @endif
            @else
            {{-- SP Terbit & SP Dibatalkan: tampilan ringkas, tidak butuh grup/aksi --}}
            <div class="space-y-2">
                @foreach ($candidates as $candidate)
                <a href="{{ route('schedule.sp-candidates.show', $candidate->id) }}"
                    class="flex items-center justify-between p-3 rounded-xl border border-slate-100 hover:bg-slate-50 transition">
                    <div class="flex items-center gap-3">
                        <div class="w-8 h-8 rounded-full bg-slate-100 flex items-center justify-center text-xs font-semibold text-slate-500">
                            {{ collect(explode(' ', $candidate->employee?->name ?? 'Pegawai'))->map(fn($w) => $w[0] ?? '')->take(2)->implode('') }}
                        </div>
                        <div>
                            <div class="font-medium text-slate-600 text-sm">{{ $candidate->employee?->name ?? 'Pegawai (nonaktif)' }}</div>
                            <div class="text-xs text-slate-400">
                                {{ $candidate->department->name }} · {{ $candidate->date->translatedFormat('d M Y') }}
                                @if ($tab === 'issued' && $candidate->spLetter)
                                · SP ke-{{ $candidate->spLetter->sp_number }}
                                @endif
                                @if ($candidate->source === 'manual')
                                · SP Manual
                                @endif
                            </div>
                            @if ($candidate->source === 'manual' && $candidate->violation_description)
                            <div class="mt-1 line-clamp-1 text-xs text-slate-500">{{ $candidate->violation_description }}</div>
                            @endif
                        </div>
                    </div>
                    <i class="fas fa-chevron-right text-slate-300 text-xs"></i>
                </a>
                @endforeach
            </div>
            @endif
        </div>
    </div>

    @if ($personalHistory->isNotEmpty())
    <div class="mt-4 rounded-2xl border border-[#dfeee1] bg-white p-5 shadow-md">
        <div class="mb-4 flex items-center gap-2">
            <i class="fas fa-user-shield text-[#2a684f]"></i>
            <div>
                <h2 class="font-semibold text-[#173f34]">Riwayat SP Saya</h2>
                <p class="mt-1 text-xs text-slate-500">Riwayat SP yang pernah diterbitkan atau diselesaikan untuk Anda</p>
            </div>
        </div>

        <div class="space-y-2">
            @foreach ($personalHistory as $candidate)
            <a href="{{ route('schedule.sp-candidates.show', $candidate->id) }}" class="flex items-center justify-between rounded-xl border border-slate-100 p-3 transition hover:bg-slate-50">
                <div class="flex items-center gap-3">
                    <div class="flex h-9 w-9 items-center justify-center rounded-full {{ $candidate->status === 'resolved_issued' ? 'bg-rose-50 text-rose-600' : 'bg-emerald-50 text-emerald-600' }}">
                        <i class="fas {{ $candidate->status === 'resolved_issued' ? 'fa-file-signature' : 'fa-circle-check' }} text-xs"></i>
                    </div>
                    <div>
                        <p class="text-sm font-medium text-slate-700">{{ $candidate->date->translatedFormat('d M Y') }}</p>
                        <p class="mt-0.5 text-xs text-slate-400">
                            {{ $candidate->department?->name ?? '-' }}
                            @if ($candidate->spLetter)
                            · SP ke-{{ $candidate->spLetter->sp_number }}
                            @endif
                        </p>
                    </div>
                </div>
                <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $candidate->status === 'resolved_issued' ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700' }}">
                    {{ $candidate->status === 'resolved_issued' ? 'SP Terbit' : 'Dibatalkan' }}
                </span>
            </a>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endsection