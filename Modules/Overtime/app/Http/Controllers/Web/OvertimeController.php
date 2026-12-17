<?php

namespace Modules\Overtime\Http\Controllers\Web;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Overtime\Contracts\Services\OvertimeServiceInterface;
use Modules\Overtime\Exceptions\OvertimeActionException;
use Modules\Overtime\Exports\OvertimeExport;

class OvertimeController extends Controller
{
    public function __construct(
        protected OvertimeServiceInterface $overtimeService
    ) {}

    public function index(Request $request)
    {
        $this->overtimeService->markSubmissionsSeen();

        $filters = $this->validatedFilters($request);
        $listing = $this->overtimeService->adminList($filters);

        return view('overtime::admin.index', [
            'requests' => $listing['requests'],
            'counts' => $listing['counts'],
            'filters' => $filters,
        ]);
    }

    public function show(int $overtimeRequest)
    {
        $overtime = $this->overtimeService->adminFind($overtimeRequest);

        abort_if(! $overtime, 404, 'Pengajuan lembur tidak ditemukan.');

        return view('overtime::admin.show', compact('overtime'));
    }

    public function approve(Request $request, int $overtimeRequest)
    {
        $validated = $request->validate([
            'rate_per_hour' => ['required', 'numeric', 'gt:0', 'max:9999999999.99'],
            'rounding' => ['nullable', 'in:down,up'],
        ], [
            'rate_per_hour.required' => 'Nominal lembur per jam wajib diisi.',
            'rate_per_hour.numeric' => 'Nominal lembur per jam harus berupa angka.',
            'rate_per_hour.gt' => 'Nominal lembur per jam harus lebih dari 0.',
            'rate_per_hour.max' => 'Nominal lembur per jam melebihi batas yang diperbolehkan.',
            'rounding.in' => 'Pilihan pembulatan jam tidak valid.',
        ]);

        try {
            $this->overtimeService->approve(
                $overtimeRequest,
                $request->user()->employee?->id,
                (float) $validated['rate_per_hour'],
                $validated['rounding'] ?? null
            );
        } catch (OvertimeActionException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('overtime.show', $overtimeRequest)
            ->with('success', 'Pengajuan lembur berhasil disetujui.');
    }

    public function reject(Request $request, int $overtimeRequest)
    {
        $validated = $request->validate([
            'reject_note' => ['required', 'string'],
        ], [
            'reject_note.required' => 'Catatan penolakan wajib diisi.',
        ]);

        try {
            $this->overtimeService->reject(
                $overtimeRequest,
                $request->user()->employee?->id,
                $validated['reject_note']
            );
        } catch (OvertimeActionException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('overtime.show', $overtimeRequest)
            ->with('success', 'Pengajuan lembur berhasil ditolak.');
    }

    public function export(Request $request)
    {
        $filters = $this->validatedFilters($request);
        $requests = $this->overtimeService->exportForAdmin($filters);

        return Excel::download(
            new OvertimeExport($requests),
            'daftar-lembur-'.$filters['period_month'].'.xlsx'
        );
    }

    protected function validatedFilters(Request $request): array
    {
        $validated = $request->validate([
            'month' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'status' => ['nullable', 'in:all,pending,approved,rejected,expired'],
            'q' => ['nullable', 'string', 'max:100'],
        ], [
            'month.regex' => 'Bulan harus menggunakan format YYYY-MM.',
            'status.in' => 'Filter status tidak valid.',
            'q.max' => 'Pencarian maksimal 100 karakter.',
        ]);

        return [
            'period_month' => $validated['month'] ?? now()->format('Y-m'),
            'status' => $validated['status'] ?? 'all',
            'search' => trim($validated['q'] ?? ''),
        ];
    }
}
