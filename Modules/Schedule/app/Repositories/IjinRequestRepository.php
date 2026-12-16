<?php

namespace Modules\Schedule\Repositories;

use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Schedule\Contracts\Repositories\IjinRequestRepositoryInterface;
use Modules\Schedule\Models\IjinRequest;

class IjinRequestRepository implements IjinRequestRepositoryInterface
{
    public function create(array $data): IjinRequest
    {
        return IjinRequest::create($data);
    }

    public function update(IjinRequest $request, array $data): IjinRequest
    {
        $request->update($data);

        return $request->fresh();
    }

    public function findById(int $id): ?IjinRequest
    {
        return IjinRequest::query()->find($id);
    }

    public function paginate(int $perPage = 15, array $filters = []): LengthAwarePaginator
    {
        return IjinRequest::query()
            ->with([
                'employee' => fn($query) => $query->withTrashed(),
                'targetSchedule.shift',
                'replacementSchedule',
                'replacementShift',
                'approver',
            ])
            ->when($filters['status'] ?? null, fn($query, $value) => $query->where('status', $value))
            ->when($filters['month'] ?? null, function ($query, $value) {
                $start = Carbon::createFromFormat('Y-m', $value)->startOfMonth();
                $query->whereBetween('target_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()]);
            })
            ->when($filters['department_id'] ?? null, function ($query, $value) {
                $query->whereHas('employee.placements', fn($q) => $q->active()->where('department_id', $value));
            })
            ->orderByDesc('target_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function forEmployee(int $employeeId): Collection
    {
        return IjinRequest::query()
            ->with(['targetSchedule.shift', 'replacementSchedule', 'replacementShift', 'approver'])
            ->where('employee_id', $employeeId)
            ->orderByDesc('target_date')
            ->orderByDesc('id')
            ->get();
    }

    public function findForEmployee(int $employeeId, int $requestId): ?IjinRequest
    {
        return IjinRequest::query()
            ->with(['targetSchedule.shift', 'replacementSchedule', 'replacementShift', 'approver'])
            ->where('employee_id', $employeeId)
            ->whereKey($requestId)
            ->first();
    }

    public function existsActiveAnchoredTo(int $employeeId, Carbon $targetDate): bool
    {
        $activeTargets = IjinRequest::query()
            ->where('employee_id', $employeeId)
            ->whereIn('status', ['pending', 'approved'])
            ->pluck('target_date');

        foreach ($activeTargets as $existing) {
            $existing = ($existing instanceof Carbon ? $existing->copy() : Carbon::parse((string) $existing))->startOfDay();
            $candidate = $targetDate->copy()->startOfDay();
            $isAfterExisting = $candidate->greaterThanOrEqualTo($existing)
                && $candidate->lessThan($existing->copy()->addMonthNoOverflow());
            $isBeforeExisting = $existing->greaterThanOrEqualTo($candidate)
                && $existing->lessThan($candidate->copy()->addMonthNoOverflow());

            if ($isAfterExisting || $isBeforeExisting) {
                return true;
            }
        }

        return false;
    }
}
