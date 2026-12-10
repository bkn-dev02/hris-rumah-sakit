<?php

namespace Modules\DailyReport\Repositories;

use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\DailyReport\Contracts\Repositories\DailyReportRepositoryInterface;
use Modules\DailyReport\Models\DailyReport;
use Modules\DailyReport\Models\DailyReportItem;
use Modules\DailyReport\Models\DailyReportPhoto;
use Modules\Master\Models\Department;
use Modules\Schedule\Models\Schedule;

class DailyReportRepository implements DailyReportRepositoryInterface
{
    public function findOwnedByEmployee(int $id, int $employeeId): ?DailyReport
    {
        return DailyReport::query()
            ->whereHas('schedule', fn ($query) => $query->where('employee_id', $employeeId))
            ->with(['schedule.shift', 'items', 'photos'])
            ->find($id);
    }

    public function listForEmployeeInMonth(int $employeeId, int $year, int $month): Collection
    {
        $startDate = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $endDate = $startDate->copy()->endOfMonth();

        return DailyReport::query()
            ->join('schedules', 'schedules.id', '=', 'daily_reports.schedule_id')
            ->where('schedules.employee_id', $employeeId)
            ->whereBetween('schedules.date', [$startDate, $endDate])
            ->with(['schedule.shift', 'items', 'photos'])
            ->orderByDesc('schedules.date')
            ->select('daily_reports.*')
            ->get();
    }

    public function findScheduleForEmployeeOnDate(int $employeeId, Carbon $date): ?Schedule
    {
        return Schedule::query()
            ->where('employee_id', $employeeId)
            ->whereDate('date', $date)
            ->first();
    }

    public function existsForSchedule(int $scheduleId): bool
    {
        return DailyReport::query()->where('schedule_id', $scheduleId)->exists();
    }

    public function createReport(array $data): DailyReport
    {
        return DailyReport::create($data);
    }

    public function createItems(int $reportId, array $items): void
    {
        foreach ($items as $item) {
            DailyReportItem::create([
                'daily_report_id' => $reportId,
                'type' => $item['type'],
                'sort_order' => $item['sort_order'],
                'content' => $item['content'],
            ]);
        }
    }

    public function createPhotos(int $reportId, array $photos): void
    {
        foreach ($photos as $photo) {
            DailyReportPhoto::create([
                'daily_report_id' => $reportId,
                'file_path' => $photo['file_path'],
                'sort_order' => $photo['sort_order'],
            ]);
        }
    }

    public function adminList(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        return $this->buildAdminQuery($filters)
            ->with(['schedule.shift', 'schedule.employee', 'items'])
            ->withCount(['items as activities_count' => fn ($q) => $q->where('type', 'activity')])
            ->orderByDesc('schedules.date')
            ->orderByDesc('daily_reports.submitted_at')
            ->select('daily_reports.*')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function adminListAll(array $filters, int $limit = 500): Collection
    {
        return $this->buildAdminQuery($filters)
            ->with(['schedule.shift', 'schedule.employee', 'items'])
            ->orderByDesc('schedules.date')
            ->orderByDesc('daily_reports.submitted_at')
            ->select('daily_reports.*')
            ->limit($limit)
            ->get();
    }

    public function adminFind(int $id): ?DailyReport
    {
        return DailyReport::query()
            ->with(['schedule.shift', 'schedule.employee', 'items', 'photos'])
            ->find($id);
    }

    public function employeesWithoutReport(Carbon $date, ?int $departmentId = null): Collection
    {
        return Schedule::query()
            ->whereDate('schedules.date', $date)
            ->where('schedules.type', 'kerja')
            ->whereDoesntHave('dailyReport')
            ->when($departmentId, function ($query) use ($departmentId) {
                $query->whereHas('employee.placements', function ($q) use ($departmentId) {
                    $q->active()->where('department_id', $departmentId);
                });
            })
            ->with(['employee', 'shift'])
            ->orderBy('schedules.employee_id')
            ->get();
    }

    public function distinctDepartments(): Collection
    {
        return Department::query()
            ->active()
            ->orderBy('name')
            ->get();
    }

    protected function buildAdminQuery(array $filters)
    {
        $query = DailyReport::query()
            ->join('schedules', 'schedules.id', '=', 'daily_reports.schedule_id')
            ->join('employees', 'employees.id', '=', 'schedules.employee_id')
            ->join('users', 'users.id', '=', 'employees.user_id');

        $search = $filters['search'] ?? null;

        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('daily_reports.title', 'like', '%'.$search.'%')
                    ->orWhere('users.name', 'like', '%'.$search.'%')
                    ->orWhere('employees.employee_number', 'like', '%'.$search.'%')
                    ->orWhereHas('items', fn ($itemQuery) => $itemQuery->where('content', 'like', '%'.$search.'%'));
            });
        } else {
            $mode = $filters['mode'] ?? 'today';

            if ($mode === 'date' && ! empty($filters['date'])) {
                $query->whereDate('schedules.date', $filters['date']);
            } elseif ($mode === 'month' && ! empty($filters['month']) && ! empty($filters['year'])) {
                $startDate = Carbon::createFromDate((int) $filters['year'], (int) $filters['month'], 1)->startOfMonth();
                $endDate = $startDate->copy()->endOfMonth();
                $query->whereBetween('schedules.date', [$startDate, $endDate]);
            } else {
                $query->whereDate('schedules.date', Carbon::today());
            }
        }

        if (! empty($filters['department_id'])) {
            $departmentId = (int) $filters['department_id'];
            $query->whereHas('schedule.employee.placements', function ($q) use ($departmentId) {
                $q->active()->where('department_id', $departmentId);
            });
        }

        return $query;
    }
}
