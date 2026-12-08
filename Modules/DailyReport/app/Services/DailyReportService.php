<?php

namespace Modules\DailyReport\Services;

use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\DailyReport\Contracts\Repositories\DailyReportRepositoryInterface;
use Modules\DailyReport\Contracts\Services\DailyReportServiceInterface;
use Modules\DailyReport\Models\DailyReport;
use RuntimeException;

class DailyReportService implements DailyReportServiceInterface
{
    public function __construct(
        protected DailyReportRepositoryInterface $dailyReportRepository
    ) {}

    public function listForMonth(int $employeeId, int $year, int $month): Collection
    {
        return $this->dailyReportRepository->listForEmployeeInMonth($employeeId, $year, $month);
    }

    public function findForEmployee(int $employeeId, int $id): DailyReport
    {
        $report = $this->dailyReportRepository->findOwnedByEmployee($id, $employeeId);

        if (! $report) {
            throw new ModelNotFoundException('Laporan tidak ditemukan.');
        }

        return $report;
    }

    public function createForEmployee(int $employeeId, array $data, array $photoFiles = []): DailyReport
    {
        $date = Carbon::createFromFormat('Y-m-d', $data['date'])->startOfDay();

        $schedule = $this->dailyReportRepository->findScheduleForEmployeeOnDate($employeeId, $date);

        if (! $schedule) {
            throw new RuntimeException('Anda tidak punya jadwal kerja pada tanggal ini.');
        }

        if ($schedule->isLibur()) {
            throw new RuntimeException('Tanggal ini adalah hari libur.');
        }

        if ($this->dailyReportRepository->existsForSchedule($schedule->id)) {
            throw new RuntimeException('Laporan untuk tanggal ini sudah dibuat.');
        }

        $items = $this->buildItems($data);

        $storedPaths = [];

        try {
            $report = DB::transaction(function () use ($schedule, $data, $items, $photoFiles, &$storedPaths) {
                $report = $this->dailyReportRepository->createReport([
                    'schedule_id' => $schedule->id,
                    'title' => $data['title'],
                    'submitted_at' => now(),
                ]);

                if (! empty($items)) {
                    $this->dailyReportRepository->createItems($report->id, $items);
                }

                $photos = $this->storePhotos($report->id, $photoFiles, $storedPaths);

                if (! empty($photos)) {
                    $this->dailyReportRepository->createPhotos($report->id, $photos);
                }

                return $report;
            });
        } catch (\Throwable $e) {
            $this->cleanupStoredFiles($storedPaths);

            throw $e;
        }

        return $this->dailyReportRepository->findOwnedByEmployee($report->id, $employeeId);
    }

    protected function buildItems(array $data): array
    {
        $items = [];

        $groups = [
            'activity' => $data['activities'] ?? [],
            'obstacle' => $data['obstacles'] ?? [],
            'plan' => $data['plans'] ?? [],
        ];

        foreach ($groups as $type => $values) {
            $sortOrder = 0;

            foreach ($values as $value) {
                $content = trim((string) $value);

                if ($content === '') {
                    continue;
                }

                $items[] = [
                    'type' => $type,
                    'sort_order' => ++$sortOrder,
                    'content' => $content,
                ];
            }
        }

        return $items;
    }

    protected function storePhotos(int $reportId, array $photoFiles, array &$storedPaths): array
    {
        $photos = [];
        $sortOrder = 0;

        foreach ($photoFiles as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            $path = $file->storeAs(
                'daily-reports/'.$reportId,
                Str::uuid().'.'.$file->getClientOriginalExtension(),
                'public'
            );

            $storedPaths[] = $path;

            $photos[] = [
                'file_path' => $path,
                'sort_order' => ++$sortOrder,
            ];
        }

        return $photos;
    }

    protected function cleanupStoredFiles(array $paths): void
    {
        foreach ($paths as $path) {
            if (Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            }
        }
    }

    public function normalizeFilters(array $input): array
    {
        $mode = in_array($input['mode'] ?? null, ['today', 'date', 'month'], true)
            ? $input['mode']
            : 'today';

        $date = $mode === 'date' ? ($input['date'] ?? null) : null;
        $month = $mode === 'month' ? (int) ($input['month'] ?? now()->month) : null;
        $year = $mode === 'month' ? (int) ($input['year'] ?? now()->year) : null;

        return [
            'mode' => $mode,
            'date' => $date,
            'month' => $month,
            'year' => $year,
            'department_id' => $input['department_id'] ?? null,
            'search' => isset($input['q']) ? trim((string) $input['q']) : null,
            'tab' => ($input['tab'] ?? null) === 'belum' ? 'belum' : 'sudah',
        ];
    }

    public function adminList(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        return $this->dailyReportRepository->adminList($filters, $perPage);
    }

    public function hasUnseenSubmissions(): bool
    {
        $latestSubmissionId = DailyReport::query()->max('id');

        return $latestSubmissionId !== null
            && $latestSubmissionId > session('last_seen_daily_report_id', 0);
    }

    public function markSubmissionsSeen(): void
    {
        $latestSubmissionId = DailyReport::query()->max('id');

        session([
            'last_seen_daily_report_id' => $latestSubmissionId
                ?? session('last_seen_daily_report_id', 0),
        ]);
    }

    public function adminFind(int $id): DailyReport
    {
        $report = $this->dailyReportRepository->adminFind($id);

        if (! $report) {
            throw new ModelNotFoundException('Laporan tidak ditemukan.');
        }

        return $report;
    }

    public function adminExportData(array $filters, int $limit = 500): array
    {
        $reports = $this->dailyReportRepository->adminListAll($filters, $limit + 1);

        $truncated = $reports->count() > $limit;

        if ($truncated) {
            $reports = $reports->take($limit);
        }

        $employeesWithoutReport = collect();

        if (empty($filters['search']) && $filters['mode'] !== 'month') {
            $date = $filters['mode'] === 'date' && ! empty($filters['date'])
                ? Carbon::createFromFormat('Y-m-d', $filters['date'])
                : Carbon::today();

            $employeesWithoutReport = $this->dailyReportRepository
                ->employeesWithoutReport($date, $filters['department_id'] ?? null);
        }

        return [
            'reports' => $reports,
            'employeesWithoutReport' => $employeesWithoutReport,
            'truncated' => $truncated,
            'limit' => $limit,
            'filters' => $filters,
        ];
    }

    public function employeesWithoutReport(array $filters): Collection
    {
        if (! empty($filters['search']) || $filters['mode'] === 'month') {
            return collect();
        }

        $date = $filters['mode'] === 'date' && ! empty($filters['date'])
            ? Carbon::createFromFormat('Y-m-d', $filters['date'])
            : Carbon::today();

        return $this->dailyReportRepository->employeesWithoutReport($date, $filters['department_id'] ?? null);
    }

    public function filterDepartments(): Collection
    {
        return $this->dailyReportRepository->distinctDepartments();
    }
}
