<?php

namespace Modules\Overtime\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Overtime\Contracts\Repositories\OvertimeRepositoryInterface;
use Modules\Overtime\Models\OvertimeAttachment;
use Modules\Overtime\Models\OvertimeRequest;

class OvertimeRepository implements OvertimeRepositoryInterface
{
    public function create(array $data): OvertimeRequest
    {
        return OvertimeRequest::create($data);
    }

    public function createAttachment(array $data): void
    {
        OvertimeAttachment::create($data);
    }

    public function existsForEmployeeOnDate(int $employeeId, string $date, array $statuses = []): bool
    {
        return OvertimeRequest::query()
            ->where('employee_id', $employeeId)
            ->whereDate('overtime_date', $date)
            ->when($statuses !== [], fn (Builder $query) => $query->whereIn('status', $statuses))
            ->exists();
    }

    public function listForEmployeeInMonth(int $employeeId, string $periodMonth): Collection
    {
        return OvertimeRequest::query()
            ->where('employee_id', $employeeId)
            ->where('period_month', $periodMonth)
            ->with('attachments')
            ->orderByDesc('overtime_date')
            ->orderByDesc('id')
            ->get();
    }

    public function findForEmployee(int $employeeId, int $id): ?OvertimeRequest
    {
        return OvertimeRequest::query()
            ->where('employee_id', $employeeId)
            ->with('attachments')
            ->find($id);
    }

    public function findForUpdate(int $id): ?OvertimeRequest
    {
        return OvertimeRequest::query()
            ->lockForUpdate()
            ->find($id);
    }

    public function adminList(array $filters): LengthAwarePaginator
    {
        return $this->adminQuery($filters)
            ->with(['employee.placements.position', 'attachments'])
            ->orderByDesc('overtime_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();
    }

    public function adminCounts(array $filters): array
    {
        $query = $this->baseAdminQuery($filters);

        return [
            'all' => (clone $query)->count(),
            'pending' => (clone $query)
                ->where('status', 'pending')
                ->where('expires_at', '>=', now())
                ->count(),
            'approved' => (clone $query)->where('status', 'approved')->count(),
            'rejected' => (clone $query)->where('status', 'rejected')->count(),
            'expired' => (clone $query)
                ->where(function (Builder $expired) {
                    $expired->where('status', 'expired')
                        ->orWhere(function (Builder $pending) {
                            $pending->where('status', 'pending')
                                ->where('expires_at', '<', now());
                        });
                })
                ->count(),
        ];
    }

    public function adminFind(int $id): ?OvertimeRequest
    {
        return OvertimeRequest::query()
            ->with(['employee.placements.position', 'attachments', 'processor'])
            ->find($id);
    }

    public function adminExport(array $filters): Collection
    {
        return $this->adminQuery($filters)
            ->with(['employee.placements.position', 'attachments'])
            ->orderByDesc('overtime_date')
            ->orderByDesc('id')
            ->get();
    }

    protected function adminQuery(array $filters): Builder
    {
        $query = $this->baseAdminQuery($filters);
        $status = $filters['status'] ?? 'all';

        if ($status === 'pending') {
            $query->where('status', 'pending')
                ->where('expires_at', '>=', now());
        } elseif ($status === 'approved') {
            $query->where('status', 'approved');
        } elseif ($status === 'rejected') {
            $query->where('status', 'rejected');
        } elseif ($status === 'expired') {
            $query->where(function (Builder $expired) {
                $expired->where('status', 'expired')
                    ->orWhere(function (Builder $pending) {
                        $pending->where('status', 'pending')
                            ->where('expires_at', '<', now());
                    });
            });
        }

        return $query;
    }

    protected function baseAdminQuery(array $filters): Builder
    {
        $query = OvertimeRequest::query()
            ->where('period_month', $filters['period_month']);
        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function (Builder $matches) use ($like) {
                $matches->where('reason', 'like', $like)
                    ->orWhereHas('employee', function (Builder $employee) use ($like) {
                        $employee->where('name', 'like', $like)
                            ->orWhereHas('placements', function (Builder $placement) use ($like) {
                                $placement->active()
                                    ->whereHas('position', fn (Builder $position) => $position->where('name', 'like', $like));
                            });
                    });
            });
        }

        return $query;
    }
}
