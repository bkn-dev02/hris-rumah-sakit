<?php

namespace Modules\Attendance\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Attendance\Contracts\Services\AttendanceCorrectionServiceInterface;
use Modules\Attendance\Contracts\Services\AttendanceServiceInterface;
use Modules\Attendance\Contracts\Services\AttendanceStatusServiceInterface;
use Modules\Attendance\Exceptions\AttendanceException;
use Modules\Attendance\Exports\AttendanceExport;
use Modules\Attendance\Exports\AttendanceSummaryExport;
use Modules\Attendance\Models\Attendance;
use Modules\Attendance\Models\AttendanceExceptionRequest;
use Modules\Attendance\Http\Requests\CorrectAttendanceStatusRequest;
use Modules\Master\Models\Department;
use Modules\Master\Models\Employee;

class AttendanceController extends Controller
{
    public function __construct(
        protected AttendanceServiceInterface $attendanceService,
        protected AttendanceCorrectionServiceInterface $correctionService,
        protected AttendanceStatusServiceInterface $statusService,
    ) {}

    public function index(Request $request)
    {
        $attendances = $this->attendanceService->paginateForDisplay(15, $request->only(['start_date', 'end_date', 'status_id']));
        $statuses = $this->statusService->activeList();
        $departments = Department::query()->orderBy('name')->get();

        return view('attendance::attendances.index', compact('attendances', 'statuses', 'departments'));
    }

    public function exportExcel(Request $request)
    {
        [$startDate, $endDate, $periodLabel, $fileSuffix] = $this->excelDateRange($request);

        return Excel::download(
            new AttendanceExport($startDate, $endDate, $periodLabel),
            'laporan-presensi-detail-'.$fileSuffix.'.xlsx'
        );
    }

    public function exportSummaryExcel(Request $request)
    {
        $filters = $this->validatedPdfFilters($request);
        $report = $this->monthlyPdfReport(
            $filters['month'],
            $filters['year'],
            $filters['department_id']
        );

        return Excel::download(
            new AttendanceSummaryExport($report['reportRows'], $report['periodLabel']),
            $this->monthlySummaryFileName('excel', $filters)
        );
    }

    public function previewPdf(Request $request)
    {
        $filters = $this->validatedPdfFilters($request);
        $report = $this->monthlyPdfReport(
            $filters['month'],
            $filters['year'],
            $filters['department_id']
        );

        return view('attendance::attendances.export-pdf-preview', [
            ...$report,
            'filters' => $filters,
        ]);
    }

    public function exportPdf(Request $request)
    {
        $filters = $this->validatedPdfFilters($request);
        $report = $this->monthlyPdfReport(
            $filters['month'],
            $filters['year'],
            $filters['department_id']
        );

        return Pdf::loadView('attendance::attendances.export-pdf', $report)
            ->setPaper('a4', 'landscape')
            ->download($this->monthlySummaryFileName('pdf', $filters));
    }

    protected function excelDateRange(Request $request): array
    {
        $validated = $request->validate([
            'period' => ['required', 'in:range,weekly,monthly'],
            'start_date' => ['required_if:period,range', 'nullable', 'date_format:Y-m-d'],
            'end_date' => ['required_if:period,range', 'nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'month' => ['required_if:period,weekly,monthly', 'nullable', 'integer', 'between:1,12'],
            'year' => ['required_if:period,weekly,monthly', 'nullable', 'integer', 'between:1900,2100'],
            'week' => ['required_if:period,weekly', 'nullable', 'integer', 'between:1,6'],
        ]);

        if ($validated['period'] === 'range') {
            $startDate = Carbon::createFromFormat('Y-m-d', $validated['start_date'])->startOfDay();
            $endDate = Carbon::createFromFormat('Y-m-d', $validated['end_date'])->endOfDay();

            return [
                $startDate,
                $endDate,
                'Periode: '.$startDate->copy()->locale('id')->translatedFormat('d F Y')
                    .' s.d. '.$endDate->copy()->locale('id')->translatedFormat('d F Y'),
                'rentang-tanggal-'.$startDate->format('Ymd').'-sd-'.$endDate->format('Ymd'),
            ];
        }

        $monthStart = Carbon::createFromDate($validated['year'], $validated['month'], 1)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        if ($validated['period'] === 'monthly') {
            return [
                $monthStart,
                $monthEnd->endOfDay(),
                'Periode: '.$monthStart->copy()->locale('id')->translatedFormat('F Y'),
                'bulanan-'.$monthStart->format('Y-m'),
            ];
        }

        $firstWeekStart = $monthStart->copy()->startOfWeek(Carbon::MONDAY);
        $lastWeekStart = $monthEnd->copy()->startOfWeek(Carbon::MONDAY);
        $weekCount = intdiv((int) $firstWeekStart->diffInDays($lastWeekStart), 7) + 1;

        if ($validated['week'] > $weekCount) {
            throw ValidationException::withMessages([
                'week' => "Bulan tersebut hanya memiliki {$weekCount} minggu.",
            ]);
        }

        $weekStart = $firstWeekStart->copy()->addWeeks($validated['week'] - 1);
        $weekEnd = $weekStart->copy()->endOfWeek(Carbon::SUNDAY);

        $periodStart = $weekStart->lt($monthStart) ? $monthStart : $weekStart;
        $periodEnd = $weekEnd->gt($monthEnd) ? $monthEnd->endOfDay() : $weekEnd->endOfDay();
        $monthLabel = $monthStart->copy()->locale('id')->translatedFormat('F Y');
        $periodLabel = 'Periode: Minggu ke-'.$validated['week'].', '.$monthLabel
            .' ('.$periodStart->copy()->locale('id')->translatedFormat('d F Y')
            .' s.d. '.$periodEnd->copy()->locale('id')->translatedFormat('d F Y').')';

        return [
            $periodStart,
            $periodEnd,
            $periodLabel,
            'mingguan-'.$monthStart->format('Y-m').'-minggu-'.$validated['week'],
        ];
    }

    protected function monthlySummaryFileName(string $format, array $filters): string
    {
        $division = $filters['department_id'] === null
            ? 'semua-divisi'
            : 'divisi-'.$filters['department_id'];

        return sprintf(
            'laporan-presensi-ringkasan-bulanan-%s-%04d-%02d-%s.%s',
            $format,
            $filters['year'],
            $filters['month'],
            $division,
            $format === 'excel' ? 'xlsx' : 'pdf'
        );
    }

    protected function validatedPdfFilters(Request $request): array
    {
        $validated = $request->validate([
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:1900,2100'],
            'department_id' => [
                'required',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === 'all') {
                        return;
                    }

                    if (filter_var($value, FILTER_VALIDATE_INT) === false
                        || ! Department::query()->whereKey((int) $value)->exists()) {
                        $fail('Divisi yang dipilih tidak valid.');
                    }
                },
            ],
        ]);

        return [
            'month' => (int) $validated['month'],
            'year' => (int) $validated['year'],
            'department_id' => $validated['department_id'] === 'all'
                ? null
                : (int) $validated['department_id'],
        ];
    }

    protected function monthlyPdfReport(int $month, int $year, ?int $departmentId): array
    {
        $monthStart = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $placementOverlappingMonth = fn($query) => $query
            ->whereDate('start_date', '<=', $monthEnd->toDateString())
            ->where(fn($query) => $query
                ->whereNull('end_date')
                ->orWhereDate('end_date', '>=', $monthStart->toDateString()));

        $employees = Employee::withTrashed()
            ->whereHas('placements', $placementOverlappingMonth)
            ->with(['placements' => fn($query) => $query
                ->where($placementOverlappingMonth)
                ->with(['department', 'position'])
                ->orderByDesc('start_date')])
            ->orderByName()
            ->get()
            ->map(fn($employee) => [
                'employee' => $employee,
                'placement' => $employee->placements->first(),
            ])
            ->filter(fn($row) => $departmentId === null
                || (int) ($row['placement']?->department_id) === $departmentId)
            ->values();

        $employeeIds = $employees
            ->map(fn($row) => $row['employee']->id)
            ->all();
        $attendanceCounts = collect();
        $permissionCounts = collect();

        if ($employeeIds !== []) {
            $attendanceCounts = Attendance::query()
                ->leftJoin('attendance_statuses as export_status', 'attendances.attendance_status_id', '=', 'export_status.id')
                ->whereIn('attendances.employee_id', $employeeIds)
                ->whereBetween('attendances.work_date', [
                    $monthStart->startOfDay()->format('Y-m-d H:i:s'),
                    $monthEnd->endOfDay()->format('Y-m-d H:i:s'),
                ])
                ->select('attendances.employee_id')
                ->selectRaw(
                    "SUM(CASE WHEN export_status.code = 'CUTI' THEN 1 ELSE 0 END) AS leave_count"
                )
                ->selectRaw(
                    "SUM(CASE WHEN COALESCE(export_status.code, '') <> 'CUTI' AND attendances.check_in_id IS NOT NULL THEN 1 ELSE 0 END) AS present_count"
                )
                ->groupBy('attendances.employee_id')
                ->get()
                ->keyBy('employee_id');

            $permissionCounts = AttendanceExceptionRequest::query()
                ->whereIn('employee_id', $employeeIds)
                ->whereBetween('work_date', [
                    $monthStart->startOfDay()->format('Y-m-d H:i:s'),
                    $monthEnd->endOfDay()->format('Y-m-d H:i:s'),
                ])
                ->approved()
                ->whereHas('status', fn($query) => $query->where('code', '!=', 'CUTI'))
                ->select('employee_id')
                ->selectRaw('COUNT(*) AS permission_count')
                ->groupBy('employee_id')
                ->pluck('permission_count', 'employee_id');
        }

        $reportRows = $employees->map(function (array $row) use ($attendanceCounts, $permissionCounts): array {
            $employee = $row['employee'];
            $placement = $row['placement'];
            $attendanceCount = $attendanceCounts->get($employee->id);

            return [
                'employee_name' => $employee->name,
                'position_name' => $placement?->position?->name ?? '-',
                'department_name' => $placement?->department?->name ?? '-',
                'present_count' => (int) ($attendanceCount?->present_count ?? 0),
                'permission_count' => (int) ($permissionCounts[$employee->id] ?? 0),
                'leave_count' => (int) ($attendanceCount?->leave_count ?? 0),
            ];
        });

        $departmentLabel = $departmentId === null
            ? 'Semua Divisi'
            : Department::query()->findOrFail($departmentId)->name;

        return [
            'reportRows' => $reportRows,
            'monthLabel' => $monthStart->locale('id')->translatedFormat('F Y'),
            'departmentLabel' => $departmentLabel,
            'periodLabel' => 'Periode: '.$monthStart->copy()->locale('id')->translatedFormat('F Y')
                .' | Divisi: '.$departmentLabel,
        ];
    }

    public function personalHistory(Request $request)
    {
        $employeeId = $this->resolveEmployeeId($request);
        $history = $this->attendanceService->historyForDisplay($employeeId);

        return view('attendance::attendances.personal-history', compact('history'));
    }

    public function show(int $attendance)
    {
        $attendance = $this->attendanceService->findById($attendance);
        $corrections = $this->correctionService->history($attendance->id);
        $statuses = $this->statusService->activeList();

        return view('attendance::attendances.show', compact('attendance', 'corrections', 'statuses'));
    }

    public function correctStatus(CorrectAttendanceStatusRequest $request, int $attendance)
    {
        try {
            $this->attendanceService->correctStatus(
                $attendance,
                $request->validated('attendance_status_id'),
                $request->validated('reason'),
                Auth::id()
            );
        } catch (AttendanceException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('attendance.attendances.show', $attendance)
            ->with('success', 'Status kehadiran berhasil dikoreksi.');
    }

    public function today(Request $request)
    {
        $employeeId = $this->resolveEmployeeId($request);

        $data = $this->attendanceService->todayForDisplay($employeeId);

        return response()->json([
            'success' => true,
            'message' => $data ? 'Data ditemukan.' : 'Belum ada absensi hari ini.',
            'data'    => $data,
        ]);
    }

    public function history(Request $request)
    {
        $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date'   => ['nullable', 'date', 'after_or_equal:start_date'],
        ]);

        $employeeId = $this->resolveEmployeeId($request);

        $data = $this->attendanceService->historyForDisplay(
            $employeeId,
            $request->input('start_date'),
            $request->input('end_date'),
        );

        return response()->json([
            'success' => true,
            'message' => 'Riwayat ditemukan.',
            'data'    => $data,
        ]);
    }

    protected function resolveEmployeeId(Request $request): int
    {
        $employee = $request->user()->employee;

        if (!$employee) {
            throw new AttendanceException('Akun Anda tidak terhubung dengan data pegawai.');
        }

        return $employee->id;
    }
}
