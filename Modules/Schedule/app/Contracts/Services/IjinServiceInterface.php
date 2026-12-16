<?php

namespace Modules\Schedule\Contracts\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Schedule\Models\IjinRequest;

interface IjinServiceInterface
{
    public function optionsForEmployee(int $employeeId, int $year, int $month): array;

    public function submit(int $employeeId, int $targetScheduleId, int $replacementScheduleId, ?string $reason): IjinRequest;

    public function approve(int $requestId, int $approverUserId, int $replacementShiftId): IjinRequest;

    public function reject(int $requestId, int $approverUserId, string $reason): IjinRequest;

    public function paginateForManagement(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function myRequests(int $employeeId): Collection;

    public function findForEmployee(int $employeeId, int $requestId): ?IjinRequest;

    public function unreadNotificationsFor(int $userId): Collection;

    public function markNotificationsRead(int $userId): void;
}
