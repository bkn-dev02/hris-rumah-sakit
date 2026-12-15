<?php

namespace Modules\Attendance\Repositories;

use Illuminate\Support\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Attendance\Contracts\Repositories\AttendanceRepositoryInterface;
use Modules\Attendance\Models\Attendance;

class AttendanceRepository implements AttendanceRepositoryInterface
{
    protected Attendance $model;

    public function __construct(Attendance $model)
    {
        $this->model = $model;
    }

    public function paginate(int $perPage = 15, array $filters = []): LengthAwarePaginator
    {
        return $this->model
            ->with([
                'employee' => fn($q) => $q->withTrashed()->with('employmentStatus'),
                'shift',
                'status',
                'checkIn',
                'checkOut',
            ])
            ->when($filters['employee_id'] ?? null, fn($query, $value) => $query->where('employee_id', $value))
            ->when($filters['status_id'] ?? null, function ($query, $value) {
                if ($value === 'unresolved') {
                    return $query->whereNull('attendance_status_id');
                }
                return $query->where('attendance_status_id', $value);
            })
            ->when($filters['start_date'] ?? null, fn($query, $value) => $query->whereDate('work_date', '>=', $value))
            ->when($filters['end_date'] ?? null, fn($query, $value) => $query->whereDate('work_date', '<=', $value))
            ->orderByDesc('work_date')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function findById(int $id): ?Attendance
    {
        return $this->model->with(['employee', 'shift', 'status', 'checkIn.location', 'checkOut.location'])->find($id);
    }

    public function findByEmployeeAndDate(int $employeeId, string $workDate): ?Attendance
    {
        return $this->model
            ->where('employee_id', $employeeId)
            ->whereDate('work_date', $workDate)
            ->first();
    }

    public function history(int $employeeId, ?string $startDate = null, ?string $endDate = null): Collection
    {
        return $this->model
            ->with(['shift', 'status', 'checkIn', 'checkOut'])
            ->where('employee_id', $employeeId)
            ->when($startDate, fn($query, $value) => $query->whereDate('work_date', '>=', $value))
            ->when($endDate, fn($query, $value) => $query->whereDate('work_date', '<=', $value))
            ->orderByDesc('work_date')
            ->get();
    }

    public function incomplete(?string $beforeDate = null): Collection
    {
        return $this->model
            ->with(['employee', 'shift', 'checkIn', 'status'])
            ->incomplete()
            ->where(function ($query) {
                $query->whereNull('attendance_status_id')
                    ->orWhere('determination_type', 'auto');
            })
            ->whereDoesntHave('status', fn($query) => $query->where('code', 'LUPA_CHECKOUT'))
            ->when($beforeDate, fn($query, $value) => $query->whereDate('work_date', '<', $value))
            ->get();
    }

    public function unresolved(): Collection
    {
        return $this->model
            ->with(['employee', 'shift'])
            ->unresolved()
            ->get();
    }

    public function create(array $data): Attendance
    {
        return $this->model->create($data);
    }

    public function update(Attendance $attendance, array $data): bool
    {
        return $attendance->update($data);
    }

    public function findOpenForEmployee(
        int $employeeId,
        ?int $attendanceId = null,
        bool $lockForUpdate = false
    ): ?Attendance
    {
        $query = $this->model
            ->with(['shift', 'checkIn', 'checkOut', 'status'])
            ->where('employee_id', $employeeId)
            ->whereNull('check_out_id')
            ->whereDoesntHave('status', fn($query) => $query->whereIn('code', ['LUPA_CHECKOUT', 'ABSEN']))
            ->when($attendanceId, fn($query, $value) => $query->whereKey($value))
            ->orderByDesc('work_date');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    public function countCheckedInForDate(string $date): int
    {
        return $this->model
            ->whereDate('work_date', $date)
            ->whereNotNull('check_in_id')
            ->count();
    }

    public function recentForDate(string $date, int $limit = 10): Collection
    {
        return $this->model
            ->with(['employee.employmentStatus', 'checkIn', 'checkOut', 'status'])
            ->whereDate('work_date', $date)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    public function getCheckInTimesForEmployeesToday(array $employeeIds): array
    {
        return Attendance::whereIn('employee_id', $employeeIds)
            ->whereDate('work_date', Carbon::today())
            ->with('checkIn')
            ->get()
            ->mapWithKeys(fn($attendance) => [
                $attendance->employee_id => $attendance->checkIn?->checked_at?->format('H:i'),
            ])
            ->toArray();
    }

    public function getAttendanceIdsForEmployeesToday(array $employeeIds): array
    {
        return Attendance::whereIn('employee_id', $employeeIds)
            ->whereDate('work_date', Carbon::today())
            ->pluck('id', 'employee_id')
            ->toArray();
    }

    public function getCheckInStatusForEmployeesToday(array $employeeIds): array
    {
        return Attendance::whereIn('employee_id', $employeeIds)
            ->whereDate('work_date', Carbon::today())
            ->with('checkIn')
            ->get()
            ->mapWithKeys(fn($attendance) => [
                $attendance->employee_id => $attendance->checkIn?->punctuality_status
            ])
            ->toArray();
    }

    public function getShiftStartTimesForEmployeesToday(array $employeeIds): array
    {
        return Attendance::whereIn('employee_id', $employeeIds)
            ->whereDate('work_date', Carbon::today())
            ->with('shift')
            ->get()
            ->mapWithKeys(fn($attendance) => [
                $attendance->employee_id => $attendance->shift?->start_time?->format('H:i'),
            ])
            ->toArray();
    }

    public function getCheckOutTimesForEmployeesToday(array $employeeIds): array
    {
        return Attendance::whereIn('employee_id', $employeeIds)
            ->whereDate('work_date', Carbon::today())
            ->with('checkOut')
            ->get()
            ->mapWithKeys(fn($attendance) => [
                $attendance->employee_id => $attendance->checkOut?->checked_at?->format('H:i'),
            ])
            ->toArray();
    }
}
