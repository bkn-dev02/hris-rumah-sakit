<?php

namespace Modules\Schedule\Contracts\Repositories;

use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Schedule\Models\ShiftSwapRequest;

interface ShiftSwapRequestRepositoryInterface
{
    public function create(array $data): ShiftSwapRequest;

    public function update(ShiftSwapRequest $request, array $data): ShiftSwapRequest;

    public function findById(int $id): ?ShiftSwapRequest;

    public function paginate(int $perPage = 15, array $filters = []): LengthAwarePaginator;

    public function forRequester(int $employeeId): Collection;

    public function forPeer(int $employeeId): Collection;

    public function findForRelated(int $employeeId, int $requestId): ?ShiftSwapRequest;

    public function dateLockedForEmployee(int $employeeId, Carbon $date, ?int $exceptRequestId = null): bool;

    public function pendingIncomingCount(int $employeeId): int;

    public function expirePendingPeer(): int;
}
