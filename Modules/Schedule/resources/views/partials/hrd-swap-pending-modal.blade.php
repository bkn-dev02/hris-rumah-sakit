@if(($pendingHrdSwaps ?? collect())->isNotEmpty())
<div id="hrd-swap-pending-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 px-4">
    <div class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl">
        <div class="flex items-start gap-3">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
                <i class="fas fa-arrow-right-arrow-left"></i>
            </div>
            <div>
                <h2 class="font-semibold text-slate-800">Permintaan Tukar Shift Menunggu Persetujuan Anda</h2>
                <p class="mt-1 text-sm text-slate-500">Ada pengajuan tukar shift yang sudah disetujui rekan dan menunggu tanggapan HRD/Admin.</p>
            </div>
        </div>

        <ul class="mt-4 max-h-72 space-y-3 overflow-y-auto">
            @foreach($pendingHrdSwaps as $swap)
            <li class="rounded-xl border border-slate-100 px-4 py-3 text-sm text-slate-700">
                <p class="font-semibold text-slate-800">{{ $swap->requester?->user?->name }} <span class="font-normal text-slate-400">→</span> {{ $swap->peer?->user?->name }}</p>
                <p class="mt-1">
                    {{ $swap->type === 'same_day' ? 'Satu hari' : 'Lintas hari' }} ·
                    {{ $swap->target_date->locale('id')->translatedFormat('l, d F Y') }}
                    @if($swap->replacement_date)
                    → {{ $swap->replacement_date->locale('id')->translatedFormat('l, d F Y') }}
                    @endif
                </p>
            </li>
            @endforeach
        </ul>

        <div class="mt-5 flex flex-wrap justify-end gap-2">
            <button type="button" id="hrd-swap-remind-later" class="rounded-xl border border-slate-200 px-5 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                Ingatkan Nanti
            </button>
            <a href="{{ route('schedule.tukar-shift.index', ['status' => 'pending_hrd']) }}" class="rounded-xl bg-[#1f4d3d] px-5 py-2.5 text-sm font-medium text-[#edf5ee] hover:bg-[#2a684f]">
                Lihat Detail
            </a>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const modal = document.getElementById('hrd-swap-pending-modal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');

        document.getElementById('hrd-swap-remind-later').addEventListener('click', function () {
            fetch('{{ route('schedule.tukar-shift.reminder.snooze') }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'Accept': 'application/json',
                },
            }).catch(() => {});
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        });
    });
</script>
@endif
