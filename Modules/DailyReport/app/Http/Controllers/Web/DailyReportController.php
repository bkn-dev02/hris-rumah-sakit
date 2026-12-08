<?php

namespace Modules\DailyReport\Http\Controllers\Web;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Modules\DailyReport\Contracts\Services\DailyReportServiceInterface;

class DailyReportController extends Controller
{
    public function __construct(
        protected DailyReportServiceInterface $dailyReportService
    ) {}

    public function index(Request $request)
    {
        $this->dailyReportService->markSubmissionsSeen();

        $filters = $this->validatedFilters($request);

        $reports = $this->dailyReportService->adminList($filters);
        $departments = $this->dailyReportService->filterDepartments();
        $employeesWithoutReport = $this->dailyReportService->employeesWithoutReport($filters);

        $summary = [
            'report_count' => $reports->total(),
            'belum_count' => $employeesWithoutReport->count(),
        ];

        return view('dailyreport::admin.index', compact(
            'filters',
            'reports',
            'departments',
            'employeesWithoutReport',
            'summary'
        ));
    }

    public function show(Request $request, int $id)
    {
        $report = $this->dailyReportService->adminFind($id);

        return view('dailyreport::admin.show', compact('report'));
    }

    public function exportPdf(Request $request)
    {
        $filters = $this->validatedFilters($request);

        $data = $this->dailyReportService->adminExportData($filters);

        if ($data['truncated']) {
            return redirect()
                ->route('dailyreport.admin.index', $request->only(['mode', 'date', 'month', 'year', 'department_id', 'q']))
                ->with('error', 'Hasil terlalu banyak (maksimal '.$data['limit'].' laporan). Persempit filter lalu coba lagi.');
        }

        $pdf = Pdf::loadView('dailyreport::admin.pdf', [
            'reports' => $data['reports'],
            'employeesWithoutReport' => $data['employeesWithoutReport'],
            'filters' => $filters,
            'printedBy' => $request->user()->employee?->name ?? $request->user()->username,
            'printedAt' => now(),
        ])->setPaper('a4', 'portrait');

        $filename = $this->buildFilename($filters);

        return $pdf->download($filename);
    }

    protected function validatedFilters(Request $request): array
    {
        $validated = $request->validate([
            'mode' => ['nullable', 'in:today,date,month'],
            'date' => ['nullable', 'required_if:mode,date', 'date_format:Y-m-d'],
            'month' => ['nullable', 'required_if:mode,month', 'integer', 'between:1,12'],
            'year' => ['nullable', 'required_if:mode,month', 'integer'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'q' => ['nullable', 'string', 'max:255'],
            'tab' => ['nullable', 'in:sudah,belum'],
        ], [
            'mode.in' => 'Mode periode tidak valid.',
            'date.date_format' => 'Format tanggal tidak valid.',
            'month.between' => 'Bulan harus antara 1 sampai 12.',
            'month.integer' => 'Bulan harus berupa angka.',
            'year.integer' => 'Tahun harus berupa angka.',
            'department_id.exists' => 'Divisi tidak ditemukan.',
            'q.max' => 'Kata kunci maksimal 255 karakter.',
        ]);

        return $this->dailyReportService->normalizeFilters($validated);
    }

    protected function buildFilename(array $filters): string
    {
        $period = now()->toDateString();

        if ($filters['mode'] === 'date' && ! empty($filters['date'])) {
            $period = $filters['date'];
        } elseif ($filters['mode'] === 'month' && $filters['month'] && $filters['year']) {
            $period = sprintf('%04d-%02d', $filters['year'], $filters['month']);
        }

        $division = 'semua-divisi';

        if (! empty($filters['department_id'])) {
            $department = $this->dailyReportService->filterDepartments()->firstWhere('id', $filters['department_id']);
            $division = $department ? Str::slug($department->name) : 'divisi';
        }

        return 'laporan-harian_'.$period.'_'.$division.'.pdf';
    }
}
