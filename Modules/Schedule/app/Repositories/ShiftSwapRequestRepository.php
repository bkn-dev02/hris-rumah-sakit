<?php

namespace Modules\Schedule\Repositories;

use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Schedule\Contracts\Repositories\ShiftSwapRequestRepositoryInterface;
use Modules\Schedule\Models\IjinRequest;
use Modules\Schedule\Models\ShiftSwapRequest;

class ShiftSwapRequestRepository implements ShiftSwapRequestRepositoryInterface
{
    protected array $relations = [
        'requester.user',
        'peer.user',
        'requesterTargetSchedule.shift',
        'requesterReplacementSchedule.shift',
        'requesterTargetShift',
        'peerReplacementShift',
        'processor',
    ];

    public function create(array $data): ShiftSwapRequest
    {
        return ShiftSwapRequest::create($data);
    }

    public function update(ShiftSwapRequest $request, array $data): ShiftSwapRequest
    {
        $request->update($data);

        return $request->fresh();
    }

    public function findById(int $id): ?ShiftSwapRequest
    {
        return ShiftSwapRequest::query()->with($this->relations)->find($id);
    }

    public function paginate(int $perPage = 15, array $filters = []): LengthAwarePaginator
    {
        return ShiftSwapRequest::query()
            ->with($this->relations)
            ->when($filters['status'] ?? null, fn($query, $value) => $query->where('status', $value))
            ->when($filters['month'] ?? null, function ($query, $value) {
                $start = Carbon::createFromFormat('Y-m', $value)->startOfMonth();
                $query->whereBetween('target_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()]);
            })
            ->when($filters['department_id'] ?? null, function ($query, $value) {
                $query->whereHas('requester.placements', fn($q) => $q->active()->where('department_id', $value));
            })
            ->orderByDesc('target_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function forRequester(int $employeeId): Collection
    {
        return ShiftSwapRequest::query()
            ->with($this->relations)
            ->where('requester_employee_id', $employeeId)
            ->orderByDesc('target_date')
            ->orderByDesc('id')
            ->get();
    }

    public function forPeer(int $employeeId): Collection
    {
        return ShiftSwapRequest::query()
            ->with($this->relations)
            ->where('peer_employee_id', $employeeId)
            ->orderByDesc('target_date')
            ->orderByDesc('id')
            ->get();
    }

    public function findForRelated(int $employeeId, int $requestId): ?ShiftSwapRequest
    {
        return ShiftSwapRequest::query()
            ->with($this->relations)
            ->whereKey($requestId)
            ->where(function ($query) use ($employeeId) {
                $query->where('requester_employee_id', $employeeId)
                    ->orWhere('peer_employee_id', $employeeId);
            })
            ->first();
    }

    public function dateLockedForEmployee(int $employeeId, Carbon $date, ?int $exceptRequestId = null): bool
    {
        $dateString = $date->toDateString();

        $swapLocked = ShiftSwapRequest::query()
            ->whereIn('status', ShiftSwapRequest::ACTIVE_STATUSES)
            ->when($exceptRequestId, fn($query) => $query->whereKeyNot($exceptRequestId))
            ->where(function ($query) use ($employeeId, $dateString) {
                $query->where(function ($inner) use ($employeeId, $dateString) {
                    $inner->where('requester_employee_id', $employeeId)
                        ->where(fn($dates) => $dates->whereDate('target_date', $dateString)
                            ->orWhereDate('replacement_date', $dateString));
                })->orWhere(function ($inner) use ($employeeId, $dateString) {
                    $inner->where('peer_employee_id', $employeeId)
                        ->where(fn($dates) => $dates->whereDate('target_date', $dateString)
                            ->orWhereDate('replacement_date', $dateString));
                });
            })
            ->exists();

        if ($swapLocked) {
            return true;
        }

        return IjinRequest::query()
            ->where('employee_id', $employeeId)
            ->whereIn('status', ['pending', 'approved'])
            ->where(fn($query) => $query->whereDate('target_date', $dateString)
                ->orWhereDate('replacement_date', $dateString))
            ->exists();
    }

    public function pendingIncomingCount(int $employeeId): int
    {
        return ShiftSwapRequest::query()
            ->where('peer_employee_id', $employeeId)
            ->where('status', 'pending_peer')
            ->count();
    }

    public function expirePendingPeer(): int
    {
        return ShiftSwapRequest::query()
            ->where('status', 'pending_peer')
            ->whereDate('target_date', '<=', Carbon::today()->toDateString())
            ->update(['status' => 'expired']);
    }
}
