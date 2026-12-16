<?php

namespace Modules\Security\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Security\Contracts\Repositories\ActivityLogRepositoryInterface;
use Modules\Security\Models\ActivityLog;

class ActivityLogRepository implements ActivityLogRepositoryInterface
{
    protected ActivityLog $model;

    public function __construct(ActivityLog $model)
    {
        $this->model = $model;
    }

    public function paginate(int $perPage = 15, array $filters = []): LengthAwarePaginator
    {
        return $this->applyFilters($this->model->with('causer'), $filters)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function all(array $filters = []): Collection
    {
        return $this->applyFilters($this->model->with('causer'), $filters)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    public function latest(int $limit = 10): Collection
    {
        return $this->model
            ->with('causer')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    public function logNames(): array
    {
        return $this->model
            ->query()
            ->distinct()
            ->orderBy('log_name')
            ->pluck('log_name')
            ->all();
    }

    public function historyForSubject(string $subjectType, int $subjectId): Collection
    {
        return $this->model
            ->with('causer')
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    protected function applyFilters(Builder $query, array $filters): Builder
    {
        $hasRelatedScope = ! empty($filters['causer_user_id']) || ! empty($filters['related_employee_id']);

        return $query
            ->when($filters['log_name'] ?? null, fn ($query, $value) => $query->where('log_name', $value))
            ->when($filters['event'] ?? null, fn ($query, $value) => $query->where('event', $value))
            ->when($filters['causer_id'] ?? null, fn ($query, $value) => $query->where('causer_id', $value))
            ->when($filters['search'] ?? null, fn ($query, $value) => $query->where('description', 'like', "%{$value}%"))
            ->when($filters['start_date'] ?? null, fn ($query, $value) => $query->whereDate('created_at', '>=', $value))
            ->when($filters['end_date'] ?? null, fn ($query, $value) => $query->whereDate('created_at', '<=', $value))
            ->when($hasRelatedScope, function (Builder $query) use ($filters) {
                $causerUserId = $filters['causer_user_id'] ?? null;
                $employeeId = $filters['related_employee_id'] ?? null;

                $query->where(function (Builder $query) use ($causerUserId, $employeeId) {
                    if ($causerUserId) {
                        $query->where('causer_id', $causerUserId);
                    }

                    if ($employeeId) {
                        $query->orWhere(function (Builder $query) use ($employeeId) {
                            $query->where('subject_type', 'Modules\Master\Models\Employee')
                                ->where('subject_id', $employeeId);
                        })
                            ->orWhere('properties->requester_employee_id', $employeeId)
                            ->orWhere('properties->peer_employee_id', $employeeId);
                    }
                });
            });
    }
}
