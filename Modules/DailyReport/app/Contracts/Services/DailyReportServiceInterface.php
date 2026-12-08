<?php

namespace Modules\DailyReport\Contracts\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\DailyReport\Models\DailyReport;

interface DailyReportServiceInterface
{
    public function listForMonth(int $employeeId, int $year, int $month): Collection;

    public function findForEmployee(int $employeeId, int $id): DailyReport;

    public function createForEmployee(int $employeeId, array $data, array $photoFiles = []): DailyReport;

    public function adminList(array $filters, int $perPage = 15): LengthAwarePaginator;

    public function hasUnseenSubmissions(): bool;

    public function markSubmissionsSeen(): void;

    public function adminFind(int $id): DailyReport;

    public function adminExportData(array $filters, int $limit = 500): array;

    public function employeesWithoutReport(array $filters): Collection;

    public function filterDepartments(): Collection;

    public function normalizeFilters(array $input): array;
}
