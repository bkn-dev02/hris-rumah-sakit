<?php

namespace Modules\Schedule\Contracts\Repositories;

use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Schedule\Models\IjinRequest;

interface IjinRequestRepositoryInterface
{
    public function create(array $data): IjinRequest;

    public function update(IjinRequest $request, array $data): IjinRequest;

    public function findById(int $id): ?IjinRequest;

    public function paginate(int $perPage = 15, array $filters = []): LengthAwarePaginator;

    public function forEmployee(int $employeeId): Collection;

    public function findForEmployee(int $employeeId, int $requestId): ?IjinRequest;

    public function existsActiveAnchoredTo(int $employeeId, Carbon $targetDate): bool;
}
