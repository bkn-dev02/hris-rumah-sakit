<?php

namespace Modules\Security\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Modules\Security\Contracts\Repositories\ActivityLogRepositoryInterface;
use Modules\Security\Contracts\Services\ActivityLogServiceInterface;

class ActivityLogService implements ActivityLogServiceInterface
{
    public function __construct(
        protected ActivityLogRepositoryInterface $activityLogRepository
    ) {}

    public function paginate(int $perPage = 15, array $filters = []): LengthAwarePaginator
    {
        return $this->activityLogRepository->paginate($perPage, $filters);
    }

    public function all(array $filters = []): Collection
    {
        return $this->activityLogRepository->all($filters);
    }

    public function latest(int $limit = 10): Collection
    {
        return $this->activityLogRepository->latest($limit);
    }

    public function logNames(): array
    {
        return $this->activityLogRepository->logNames();
    }

    public function historyFor(Model $subject): Collection
    {
        return $this->activityLogRepository->historyForSubject(get_class($subject), $subject->getKey());
    }
}
