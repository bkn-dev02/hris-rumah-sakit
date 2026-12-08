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
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999.99'],
        ], [
            'amount.required' => 'Nominal persetujuan wajib diisi.',
            'amount.numeric' => 'Nominal persetujuan harus berupa angka.',
            'amount.gt' => 'Nominal persetujuan harus lebih dari 0.',
            'amount.max' => 'Nominal persetujuan melebihi batas yang diperbolehkan.',
        ]);

        try {
            $this->overtimeService->approve(
                $overtimeRequest,
                $request->user()->employee?->id,
                (float) $validated['amount']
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
            'status' => ['nullable', 'in:all,pending,approved,expired'],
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
