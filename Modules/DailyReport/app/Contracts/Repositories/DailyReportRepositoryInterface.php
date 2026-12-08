<?php

namespace Modules\DailyReport\Contracts\Repositories;

use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\DailyReport\Models\DailyReport;
use Modules\Schedule\Models\Schedule;

interface DailyReportRepositoryInterface
{
    public function findOwnedByEmployee(int $id, int $employeeId): ?DailyReport;

    public function listForEmployeeInMonth(int $employeeId, int $year, int $month): Collection;

    public function findScheduleForEmployeeOnDate(int $employeeId, Carbon $date): ?Schedule;

    public function existsForSchedule(int $scheduleId): bool;

    public function createReport(array $data): DailyReport;

    public function createItems(int $reportId, array $items): void;

    public function createPhotos(int $reportId, array $photos): void;

    public function adminList(array $filters, int $perPage = 15): LengthAwarePaginator;

    public function adminListAll(array $filters, int $limit = 500): Collection;

    public function adminFind(int $id): ?DailyReport;

    public function employeesWithoutReport(Carbon $date, ?int $departmentId = null): Collection;

    public function distinctDepartments(): Collection;
}
