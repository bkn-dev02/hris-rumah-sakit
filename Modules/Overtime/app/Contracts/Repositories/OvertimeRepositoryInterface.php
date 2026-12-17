<?php

namespace Modules\Overtime\Contracts\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\Overtime\Models\OvertimeRequest;

interface OvertimeRepositoryInterface
{
    public function create(array $data): OvertimeRequest;

    public function createAttachment(array $data): void;

    public function existsForEmployeeOnDate(int $employeeId, string $date, array $statuses = []): bool;

    public function listForEmployeeInMonth(int $employeeId, string $periodMonth): Collection;

    public function findForEmployee(int $employeeId, int $id): ?OvertimeRequest;

    public function findForUpdate(int $id): ?OvertimeRequest;

    public function adminList(array $filters): LengthAwarePaginator;

    public function adminCounts(array $filters): array;

    public function adminFind(int $id): ?OvertimeRequest;

    public function adminExport(array $filters): Collection;
}
