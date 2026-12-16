<?php

namespace Modules\Schedule\Contracts\Services;

use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Schedule\Models\ShiftSwapRequest;
use Modules\Security\Models\User;

interface ShiftSwapServiceInterface
{
    public function optionsForEmployee(int $employeeId, int $year, int $month): array;

    public function candidatesForTarget(int $employeeId, Carbon $targetDate, string $type = 'cross_day'): Collection;

    public function replacementOptions(int $employeeId, int $peerEmployeeId, Carbon $targetDate): array;

    public function submit(int $employeeId, int $peerEmployeeId, Carbon $targetDate, ?Carbon $replacementDate, ?string $reason, string $type = 'cross_day'): ShiftSwapRequest;

    public function peerAccept(int $requestId, int $peerEmployeeId): ShiftSwapRequest;

    public function peerReject(int $requestId, int $peerEmployeeId, ?string $reason): ShiftSwapRequest;

    public function cancel(int $requestId, int $employeeId): ShiftSwapRequest;

    public function hrdApprove(int $requestId, int $approverUserId): ShiftSwapRequest;

    public function hrdReject(int $requestId, int $approverUserId, string $reason): ShiftSwapRequest;

    public function expirePendingPeer(): int;

    public function paginateForManagement(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function forRequester(int $employeeId): Collection;

    public function forPeer(int $employeeId): Collection;

    public function findForRelated(int $employeeId, int $requestId): ?ShiftSwapRequest;

    public function pendingIncomingCount(int $employeeId): int;

    public function notificationsFor(int $userId): Collection;

    public function unreadNotificationCount(int $userId): int;

    public function markNotificationsRead(int $userId): void;

    public function scheduleChanges(ShiftSwapRequest $request): array;

    public function departmentComparison(ShiftSwapRequest $request): array;

    public function restWarnings(ShiftSwapRequest $request): array;

    public function pendingHrdSwapsForReminder(User $user): Collection;

    public function snoozeHrdReminder(User $user): void;
}
