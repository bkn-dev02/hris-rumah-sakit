<dialog id="attendance-excel-export-modal" class="fixed left-1/2 top-1/2 m-0 max-h-[90vh] w-11/12 max-w-xl -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-2xl p-0 shadow-xl backdrop:bg-slate-950/50">
    <form method="GET" action="{{ route('attendance.attendances.export.excel') }}" class="p-6">
        <div class="mb-5 flex items-start justify-between gap-4">
            <div>
                <h2 class="text-lg font-semibold text-[#173f34]">Export Rekap Absensi Excel</h2>
                <p class="mt-1 text-sm text-slate-500">Pilih periode data yang ingin diunduh.</p>
            </div>
            <button type="button" data-close-export-modal aria-label="Tutup" class="text-xl text-slate-400 hover:text-slate-700">&times;</button>
        </div>

        <label for="excel-period" class="mb-1 block text-sm font-medium text-slate-700">Kategori waktu</label>
        <select id="excel-period" name="period" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-2 focus:ring-[#dfeee1]">
            <option value="range">Rentang tanggal</option>
            <option value="weekly">Mingguan</option>
            <option value="monthly">Bulanan</option>
        </select>

        <div data-period-panel="range" class="mt-4 grid gap-4 sm:grid-cols-2">
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Dari tanggal</label>
                <input type="date" name="start_date" required value="{{ now()->startOfMonth()->toDateString() }}"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-2 focus:ring-[#dfeee1]">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Sampai tanggal</label>
                <input type="date" name="end_date" required value="{{ now()->toDateString() }}"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-2 focus:ring-[#dfeee1]">
            </div>
        </div>

        <div data-period-panel="weekly" class="mt-4 grid gap-4 sm:grid-cols-3" hidden>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Bulan</label>
                <select name="month" required disabled class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @foreach (range(1, 12) as $month)
                    <option value="{{ $month }}" @selected($month === now()->month)>{{ \Carbon\Carbon::createFromDate(2000, $month, 1)->locale('id')->translatedFormat('F') }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Tahun</label>
                <input type="number" name="year" required disabled min="1900" max="2100" value="{{ now()->year }}"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Minggu ke</label>
                <select name="week" required disabled class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @foreach (range(1, 6) as $week)
                    <option value="{{ $week }}">Minggu {{ $week }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div data-period-panel="monthly" class="mt-4 grid gap-4 sm:grid-cols-2" hidden>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Bulan</label>
                <select name="month" required disabled class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @foreach (range(1, 12) as $month)
                    <option value="{{ $month }}" @selected($month === now()->month)>{{ \Carbon\Carbon::createFromDate(2000, $month, 1)->locale('id')->translatedFormat('F') }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Tahun</label>
                <input type="number" name="year" required disabled min="1900" max="2100" value="{{ now()->year }}"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
        </div>

        <div class="mt-6 flex justify-end gap-2">
            <button type="button" data-close-export-modal class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50">Batal</button>
            <button type="submit" class="rounded-lg bg-[#173f34] px-4 py-2 text-sm font-medium text-white hover:bg-[#2a684f]">Unduh Excel</button>
        </div>
    </form>
</dialog>

<dialog id="attendance-pdf-export-modal" class="fixed left-1/2 top-1/2 m-0 max-h-[90vh] w-11/12 max-w-lg -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-2xl p-0 shadow-xl backdrop:bg-slate-950/50">
    <form method="GET" action="{{ route('attendance.attendances.export.pdf.preview') }}" class="p-6">
        <div class="mb-5 flex items-start justify-between gap-4">
            <div>
                <h2 class="text-lg font-semibold text-[#173f34]">Preview Laporan Absensi PDF</h2>
                <p class="mt-1 text-sm text-slate-500">Pilih periode dan divisi untuk melihat preview sebelum mengunduh.</p>
            </div>
            <button type="button" data-close-export-modal aria-label="Tutup" class="text-xl text-slate-400 hover:text-slate-700">&times;</button>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Bulan</label>
                <select name="month" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @foreach (range(1, 12) as $month)
                    <option value="{{ $month }}" @selected($month === now()->month)>{{ \Carbon\Carbon::createFromDate(2000, $month, 1)->locale('id')->translatedFormat('F') }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Tahun</label>
                <input type="number" name="year" required min="1900" max="2100" value="{{ now()->year }}"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
        </div>

        <div class="mt-4">
            <label class="mb-1 block text-sm font-medium text-slate-700">Divisi</label>
            <select name="department_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="all">Semua Divisi</option>
                @foreach ($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
                @endforeach
            </select>
        </div>

        <div class="mt-6 flex justify-end gap-2">
            <button type="button" data-close-export-modal class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50">Batal</button>
            <button type="submit" class="rounded-lg bg-rose-700 px-4 py-2 text-sm font-medium text-white hover:bg-rose-800">Lihat Preview</button>
        </div>
    </form>
</dialog>

<dialog id="attendance-summary-excel-export-modal" class="fixed left-1/2 top-1/2 m-0 max-h-[90vh] w-11/12 max-w-lg -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-2xl p-0 shadow-xl backdrop:bg-slate-950/50">
    <form method="GET" action="{{ route('attendance.attendances.export.summary-excel') }}" class="p-6">
        <div class="mb-5 flex items-start justify-between gap-4">
            <div>
                <h2 class="text-lg font-semibold text-[#173f34]">Export Excel Ringkasan Presensi</h2>
                <p class="mt-1 text-sm text-slate-500">Format ringkasan mengikuti laporan PDF.</p>
            </div>
            <button type="button" data-close-export-modal aria-label="Tutup" class="text-xl text-slate-400 hover:text-slate-700">&times;</button>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Bulan</label>
                <select name="month" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @foreach (range(1, 12) as $month)
                    <option value="{{ $month }}" @selected($month === now()->month)>{{ \Carbon\Carbon::createFromDate(2000, $month, 1)->locale('id')->translatedFormat('F') }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Tahun</label>
                <input type="number" name="year" required min="1900" max="2100" value="{{ now()->year }}"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
        </div>

        <div class="mt-4">
            <label class="mb-1 block text-sm font-medium text-slate-700">Divisi</label>
            <select name="department_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="all">Semua Divisi</option>
                @foreach ($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
                @endforeach
            </select>
        </div>

        <div class="mt-6 flex justify-end gap-2">
            <button type="button" data-close-export-modal class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50">Batal</button>
            <button type="submit" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800">Unduh Excel</button>
        </div>
    </form>
</dialog>

<script>
    (() => {
        const periodSelect = document.getElementById('excel-period');

        if (periodSelect) {
            const periodPanels = document.querySelectorAll('[data-period-panel]');
            const updatePeriodFields = () => {
                periodPanels.forEach((panel) => {
                    const active = panel.dataset.periodPanel === periodSelect.value;
                    panel.hidden = !active;
                    panel.querySelectorAll('input, select').forEach((field) => {
                        field.disabled = !active;
                    });
                });
            };

            periodSelect.addEventListener('change', updatePeriodFields);
            updatePeriodFields();
        }

        document.querySelectorAll('[data-open-export-modal]').forEach((button) => {
            button.addEventListener('click', () => {
                document.getElementById(button.dataset.openExportModal)?.showModal();
            });
        });

        document.querySelectorAll('[data-close-export-modal]').forEach((button) => {
            button.addEventListener('click', () => button.closest('dialog')?.close());
        });
    })();
</script>
