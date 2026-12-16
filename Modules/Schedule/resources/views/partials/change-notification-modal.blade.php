@if(($scheduleChangeNotifications ?? collect())->isNotEmpty())
<div id="schedule-change-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 px-4">
    <div class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl">
        <div class="flex items-start gap-3">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#edf5ee] text-[#1f4d3d]">
                <i class="fas fa-calendar-day"></i>
            </div>
            <div>
                <h2 class="font-semibold text-slate-800">Perubahan Jadwal di Unit Anda</h2>
                <p class="mt-1 text-sm text-slate-500">Jadwal berikut telah diperbarui melalui persetujuan ijin.</p>
            </div>
        </div>

        <ul class="mt-4 max-h-72 space-y-3 overflow-y-auto">
            @foreach($scheduleChangeNotifications as $notification)
            @php($ijin = $notification->ijinRequest)
            <li class="rounded-xl border border-slate-100 px-4 py-3 text-sm text-slate-700">
                <p class="font-semibold text-slate-800">{{ $ijin->employee?->name }}</p>
                <p class="mt-1">
                    {{ $ijin->target_date->locale('id')->translatedFormat('l, d F Y') }} menjadi <span class="font-medium">libur</span>,
                    dan {{ $ijin->replacement_date->locale('id')->translatedFormat('l, d F Y') }} menjadi
                    <span class="font-medium">masuk shift {{ $ijin->replacementShift?->name ?? '-' }}</span>.
                </p>
            </li>
            @endforeach
        </ul>

        <div class="mt-5 flex justify-end">
            <button type="button" id="schedule-change-ok" class="rounded-xl bg-[#1f4d3d] px-5 py-2.5 text-sm font-medium text-[#edf5ee] hover:bg-[#2a684f]">
                Oke, Mengerti
            </button>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const modal = document.getElementById('schedule-change-modal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');

        document.getElementById('schedule-change-ok').addEventListener('click', function () {
            fetch('{{ route('schedule.ijin.notifications.read') }}', {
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
