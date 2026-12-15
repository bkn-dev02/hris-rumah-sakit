<?php

namespace Modules\Attendance\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Attendance\Contracts\Repositories\AttendanceCorrectionRepositoryInterface;
use Modules\Attendance\Contracts\Repositories\AttendanceExceptionRequestRepositoryInterface;
use Modules\Attendance\Contracts\Repositories\AttendanceLocationRepositoryInterface;
use Modules\Attendance\Contracts\Repositories\AttendanceRepositoryInterface;
use Modules\Attendance\Contracts\Repositories\AttendanceStatusRepositoryInterface;
use Modules\Attendance\Contracts\Services\AttendanceServiceInterface;
use Modules\Attendance\Models\Attendance;
use Modules\Master\Contracts\Services\EmployeeServiceInterface;
use Modules\Attendance\Exceptions\AttendanceException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Carbon;
use Modules\Schedule\Contracts\Services\SpCandidateServiceInterface;
use Illuminate\Support\Facades\Log;
use Modules\Schedule\Contracts\Services\ScheduleServiceInterface;
use Modules\Schedule\Models\Schedule;
use Modules\Attendance\Models\AttendanceExceptionRequest;
use Modules\Attendance\Models\CheckIn;
use Modules\Leave\Models\Holiday;
use Modules\Master\Models\Shift;

class AttendanceService implements AttendanceServiceInterface
{

    protected const DEFAULT_LATE_TOLERANCE_MINUTES = 0;
    protected const DEFAULT_EARLY_LEAVE_TOLERANCE_MINUTES = 15;

    public function __construct(
        protected AttendanceRepositoryInterface $attendanceRepository,
        protected AttendanceLocationRepositoryInterface $locationRepository,
        protected AttendanceStatusRepositoryInterface $statusRepository,
        protected AttendanceExceptionRequestRepositoryInterface $exceptionRepository,
        protected AttendanceCorrectionRepositoryInterface $correctionRepository,
        protected EmployeeServiceInterface $employeeService,
    ) {}

    public function assertCanCheckIn(int $employeeId, ?int $checkInId = null): void
    {
        if ($this->findCheckoutableAttendance($employeeId, null, true)) {
            throw new AttendanceException(
                'Anda masih memiliki presensi shift sebelumnya yang belum checkout.'
            );
        }

        $workDate = Carbon::today();

        if ($this->attendanceRepository->findByEmployeeAndDate($employeeId, $workDate->toDateString())) {
            throw new AttendanceException('Data absensi untuk hari ini sudah ada.');
        }

        $hasEmergencyToday = CheckIn::where('employee_id', $employeeId)
            ->when($checkInId, fn($query, $id) => $query->where('id', '!=', $id))
            ->whereDate('checked_at', $workDate)
            ->where('type', 'emergency')
            ->whereIn('emergency_status', ['pending', 'approved'])
            ->exists();

        if ($hasEmergencyToday) {
            throw new AttendanceException('Anda memiliki presensi darurat yang masih diproses/disetujui hari ini.');
        }

        $resolved = app(ScheduleServiceInterface::class)
            ->resolveEffectiveShift($employeeId, $workDate);

        if (!$resolved['shift_id']) {
            throw new AttendanceException('Anda belum memiliki jadwal shift aktif. Hubungi admin.');
        }
    }

    public function checkIn(int $employeeId, int $checkInId): Attendance
    {
        return DB::transaction(function () use ($employeeId, $checkInId) {
            $this->assertCanCheckIn($employeeId, $checkInId);
            $workDate = Carbon::today();

            $resolved = app(ScheduleServiceInterface::class)
                ->resolveEffectiveShift($employeeId, $workDate);

            if (!$resolved['shift_id']) {
                throw new AttendanceException('Anda belum memiliki jadwal shift aktif. Hubungi admin.');
            }

            $shift = Shift::find($resolved['shift_id']);
            $checkIn = CheckIn::find($checkInId);

            if ($checkIn && $shift) {
                $shiftStart = Carbon::parse($workDate->toDateString() . ' ' . $shift->start_time->format('H:i'))
                    ->addMinutes(self::DEFAULT_LATE_TOLERANCE_MINUTES);

                $checkIn->update([
                    'punctuality_status' => $checkIn->checked_at->greaterThan($shiftStart) ? 'late' : 'ontime',
                ]);
            }

            $attendance = $this->attendanceRepository->create([
                'employee_id' => $employeeId,
                'work_date' => $workDate,
                'shift_id' => $resolved['shift_id'],
                'check_in_id' => $checkInId,
                'source' => 'mobile',
            ]);

            Cache::forget("attendance:summary:{$workDate->toDateString()}");
            Cache::forget("attendance:recent:{$workDate->toDateString()}:10");

            $this->notifyScheduleModuleOfLateCheckin($employeeId, $workDate, $resolved['shift_id']);

            return $attendance;
        });
    }

    protected function notifyScheduleModuleOfLateCheckin(int $employeeId, Carbon $workDate, int $shiftId): void
    {
        try {
            app(SpCandidateServiceInterface::class)
                ->handleLateCheckin($employeeId, $workDate, $shiftId, Carbon::now());
        } catch (\Throwable $e) {
            Log::warning(
                "Gagal sync SP Candidate saat check-in pegawai {$employeeId}: {$e->getMessage()}"
            );
        }
    }

    public function checkOut(int $employeeId, int $checkOutId, ?int $attendanceId = null): Attendance
    {
        return DB::transaction(function () use ($employeeId, $checkOutId, $attendanceId) {

            $attendance = $this->findCheckoutableAttendance($employeeId, $attendanceId, true, false);

            if (!$attendance) {
                throw new AttendanceException(
                    'Tidak ada presensi terbuka yang masih dapat checkout. Batas checkout mungkin sudah lewat.'
                );
            }

            $this->attendanceRepository->update($attendance, [
                'check_out_id' => $checkOutId,
            ]);

            $attendance = $attendance->fresh(['shift', 'checkIn', 'checkOut', 'employee']);

            $this->resolveStatusFor($attendance);

            $workDate = $attendance->work_date->toDateString();
            Cache::forget("attendance:summary:{$workDate}");
            Cache::forget("attendance:recent:{$workDate}:10");

            return $attendance->fresh();
        });
    }

    public function assertCanCheckOut(int $employeeId, ?int $attendanceId = null): void
    {
        $attendance = $this->findCheckoutableAttendance($employeeId, $attendanceId, true);

        if (!$attendance) {
            throw new AttendanceException(
                'Tidak ada presensi terbuka yang masih dapat checkout. Batas checkout mungkin sudah lewat.'
            );
        }

        $hasDailyReport = Schedule::query()
            ->where('employee_id', $attendance->employee_id)
            ->whereDate('date', $attendance->work_date->toDateString())
            ->where('type', 'kerja')
            ->where('shift_id', $attendance->shift_id)
            ->whereHas('dailyReport')
            ->exists();

        if (!$hasDailyReport) {
            throw new AttendanceException('Laporan harian untuk jadwal kerja ini wajib diisi sebelum check-out.');
        }
    }

    public function todayFor(int $employeeId): ?Attendance
    {
        return $this->findCheckoutableAttendance($employeeId)
            ?? $this->attendanceRepository->findByEmployeeAndDate($employeeId, Carbon::today()->toDateString());
    }

    protected function findCheckoutableAttendance(
        int $employeeId,
        ?int $attendanceId = null,
        bool $lockForUpdate = false,
        bool $markExpired = true
    ): ?Attendance {
        $attendance = $this->attendanceRepository->findOpenForEmployee(
            $employeeId,
            $attendanceId,
            $lockForUpdate
        );

        if (!$attendance || now()->lessThanOrEqualTo($this->checkoutDeadline($attendance))) {
            return $attendance;
        }

        if ($markExpired) {
            $this->markForgottenCheckout($attendance);
        }

        return null;
    }

    protected function checkoutDeadline(Attendance $attendance): Carbon
    {
        if (!$attendance->shift) {
            throw new AttendanceException('Shift pada data presensi tidak ditemukan.');
        }

        [, $shiftEnd] = $this->shiftWindow(
            $attendance->shift,
            $attendance->work_date->toDateString()
        );

        return $shiftEnd->endOfDay();
    }

    public function recentTodayForDisplay(int $limit = 50): array
    {
        $today = Carbon::today()->toDateString();

        return Cache::remember("attendance:recent:{$today}:{$limit}", now()->addMinutes(10), function () use ($limit) {
            return $this->recentToday($limit)
                ->map(fn($attendance) => $this->toDisplayArray($attendance))
                ->all();
        });
    }

    protected function toDisplayArray(Attendance $attendance): array
    {
        [$badgeLabel, $badgeColor] = match (true) {
            $attendance->status?->code === 'CUTI' => [$attendance->status->name, 'sky'],
            $attendance->status?->code === 'ABSEN' => [$attendance->status->name, 'rose'],
            is_null($attendance->check_out_id) => ['Belum Check Out', 'amber'],
            is_null($attendance->attendance_status_id) => ['Perlu Review', 'slate'],
            $attendance->status->code === 'TERLAMBAT' => [$attendance->status->name, 'rose'],
            default => [$attendance->status->name, 'emerald'],
        };

        return [
            'id' => $attendance->id,
            'work_date' => $attendance->work_date->translatedFormat('d M Y'),
            'employee_name' => $attendance->employee->name ?? '-',
            'employment_status_name' => $attendance->employee->employmentStatus->name ?? '-',
            'employee_position_name' => $attendance->employee->currentPosition()?->name ?? '-',
            'check_in_time' => $attendance->checkIn?->checked_at?->format('H:i') ?? '-',
            'check_in_photo_url'      => $attendance->checkIn?->photo
                ? asset('storage/' . $attendance->checkIn->photo)
                : null,
            'check_out_time' => $attendance->checkOut?->checked_at?->format('H:i'),
            'check_out_photo_url'      => $attendance->checkOut?->photo
                ? asset('storage/' . $attendance->checkOut->photo)
                : null,
            'shift_name' => $attendance->shift->name ?? '-',
            'start_time' => $attendance->shift?->start_time
                ? Carbon::parse($attendance->shift->start_time)->format('H:i')
                : null,
            'end_time' => $attendance->shift?->end_time
                ? Carbon::parse($attendance->shift->end_time)->format('H:i')
                : null,
            'badge_label' => $badgeLabel,
            'badge_color' => $badgeColor,
            'punctuality_status' => $attendance->checkIn?->punctuality_status,
            'punctuality_label' => match ($attendance->checkIn?->punctuality_status) {
                'ontime' => 'Tepat Waktu',
                'late' => 'Terlambat',
                default => null,
            },
        ];
    }

    public function paginateForDisplay(int $perPage = 25, array $filters = []): LengthAwarePaginator
    {
        $today = Carbon::today()->toDateString();

        $filters['start_date'] = $filters['start_date'] ?? $today;
        $filters['end_date']   = $filters['end_date'] ?? $today;

        return $this->attendanceRepository
            ->paginate($perPage, $filters)
            ->through(fn(Attendance $attendance) => $this->toDisplayArray($attendance));
    }

    public function paginate(int $perPage = 25, array $filters = []): LengthAwarePaginator
    {
        return $this->attendanceRepository->paginate($perPage, $filters);
    }

    public function findById(int $id): Attendance
    {
        $attendance = $this->attendanceRepository->findById($id);

        if (!$attendance) {
            throw new ModelNotFoundException('Data absensi tidak ditemukan.');
        }

        return $attendance;
    }

    public function history(int $employeeId, ?string $startDate = null, ?string $endDate = null): Collection
    {
        return $this->attendanceRepository->history($employeeId, $startDate, $endDate);
    }

    public function correctStatus(int $attendanceId, int $newStatusId, string $reason, int $correctedBy): Attendance
    {
        return DB::transaction(function () use ($attendanceId, $newStatusId, $reason, $correctedBy) {

            $attendance = $this->findById($attendanceId);

            $this->correctionRepository->create([
                'attendance_id'       => $attendance->id,
                'previous_status_id'  => $attendance->attendance_status_id,
                'new_status_id'       => $newStatusId,
                'reason'              => $reason,
                'corrected_by'        => $correctedBy,
            ]);

            $this->attendanceRepository->update($attendance, [
                'attendance_status_id'  => $newStatusId,
                'determination_type'    => 'manual',
            ]);

            return $attendance->fresh();
        });
    }

    public function resolveCompletedStatuses(): int
    {
        $attendances = $this->attendanceRepository->unresolved();

        foreach ($attendances as $attendance) {
            $this->resolveStatusFor($attendance);
        }

        return $attendances->count();
    }

    public function flagForgottenCheckouts(string $beforeDate): int
    {
        $attendances = $this->attendanceRepository->incomplete($beforeDate);
        $flagged = 0;

        foreach ($attendances as $attendance) {
            if (now()->lessThanOrEqualTo($this->checkoutDeadline($attendance))) {
                continue;
            }

            if ($this->markForgottenCheckout($attendance)) {
                $flagged++;
            }
        }

        return $flagged;
    }

    public function flagAbsentEmployees(string $date, ?string $windowStart = null, ?string $windowEnd = null): int
    {
        if (Holiday::query()->whereDate('date', $date)->exists()) {
            return 0;
        }

        $absentStatus = $this->statusRepository->findByCode('ABSEN');

        if (! $absentStatus) {
            throw new AttendanceException('Status ABSEN belum tersedia. Jalankan seeder Attendance.');
        }

        $approvedEmployeeIds = AttendanceExceptionRequest::query()
            ->whereDate('work_date', $date)
            ->approved()
            ->pluck('employee_id');

        $emergencyEmployeeIds = CheckIn::query()
            ->whereDate('checked_at', $date)
            ->where('type', 'emergency')
            ->whereIn('emergency_status', ['pending', 'approved'])
            ->pluck('employee_id');

        // Only today's schedules are evaluated, so yesterday's cross-midnight shifts stay untouched.
        $schedules = Schedule::query()
            ->whereDate('date', $date)
            ->where('type', 'kerja')
            ->whereNotNull('shift_id')
            ->whereHas('shift', function ($query) use ($windowStart, $windowEnd) {
                $query->when($windowStart, fn($q) => $q->whereTime('start_time', '>=', $windowStart))
                    ->when($windowEnd, fn($q) => $q->whereTime('start_time', '<', $windowEnd));
            })
            ->whereHas('employee', fn($query) => $query->where('is_active', true))
            ->whereDoesntHave('employee.attendances', fn($query) => $query->whereDate('work_date', $date))
            ->when($approvedEmployeeIds->isNotEmpty(), fn($query) => $query->whereNotIn('employee_id', $approvedEmployeeIds))
            ->when($emergencyEmployeeIds->isNotEmpty(), fn($query) => $query->whereNotIn('employee_id', $emergencyEmployeeIds))
            ->get();

        $flagged = 0;

        foreach ($schedules as $schedule) {
            try {
                $this->attendanceRepository->create([
                    'employee_id' => $schedule->employee_id,
                    'work_date' => $date,
                    'shift_id' => $schedule->shift_id,
                    'attendance_status_id' => $absentStatus->id,
                    'determination_type' => 'auto',
                    'source' => 'system',
                ]);
                $flagged++;
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        if ($flagged > 0) {
            Cache::forget("attendance:summary:{$date}");
            Cache::forget("attendance_summary:{$date}");
            Cache::forget("attendance:recent:{$date}:10");
            Cache::forget("attendance:recent:{$date}:50");
        }

        return $flagged;
    }

    protected function markForgottenCheckout(Attendance $attendance): bool
    {
        $approvedException = $this->exceptionRepository->findApprovedForDate(
            $attendance->employee_id,
            $attendance->work_date->toDateString()
        );

        if ($approvedException) {
            if (
                $attendance->attendance_status_id === $approvedException->attendance_status_id
                && $attendance->determination_type === 'manual'
            ) {
                return false;
            }

            $data = [
                'attendance_status_id' => $approvedException->attendance_status_id,
                'determination_type' => 'manual',
            ];
        } else {
            if ($attendance->determination_type === 'manual' && $attendance->attendance_status_id !== null) {
                return false;
            }

            $forgottenStatus = $this->statusRepository->findByCode('LUPA_CHECKOUT');

            if (!$forgottenStatus) {
                throw new AttendanceException(
                    'Status LUPA_CHECKOUT belum tersedia. Jalankan seeder Attendance.'
                );
            }

            if (
                $attendance->attendance_status_id === $forgottenStatus->id
                && $attendance->determination_type === 'auto'
            ) {
                return false;
            }

            $data = [
                'attendance_status_id' => $forgottenStatus->id,
                'determination_type' => 'auto',
            ];
        }

        $this->attendanceRepository->update($attendance, $data);
        $workDate = $attendance->work_date->toDateString();
        Cache::forget("attendance:summary:{$workDate}");
        Cache::forget("attendance:recent:{$workDate}:10");

        return true;
    }

    protected function resolveStatusFor(Attendance $attendance): void
    {
        if (!$attendance->isComplete()) {
            return;
        }

        $approvedException = $this->exceptionRepository->findApprovedForDate(
            $attendance->employee_id,
            $attendance->work_date->toDateString()
        );

        if ($approvedException) {
            $this->attendanceRepository->update($attendance, [
                'attendance_status_id'  => $approvedException->attendance_status_id,
                'determination_type'    => 'manual',
            ]);

            return;
        }

        $shift = $attendance->shift;
        $workDate = $attendance->work_date->toDateString();

        $checkInTime = $attendance->checkIn->checked_at;
        $checkOutTime = $attendance->checkOut->checked_at;

        [$shiftStart, $shiftEnd] = $this->shiftWindow($shift, $workDate);

        $lateThreshold = $shiftStart->copy()->addMinutes(self::DEFAULT_LATE_TOLERANCE_MINUTES);
        $earlyLeaveThreshold = $shiftEnd->copy()->subMinutes(self::DEFAULT_EARLY_LEAVE_TOLERANCE_MINUTES);

        $isLate = $checkInTime->greaterThan($lateThreshold);
        $isEarlyLeave = $checkOutTime->lessThan($earlyLeaveThreshold);

        $workedMinutes = $checkInTime->diffInMinutes($checkOutTime);
        $shiftDurationMinutes = $shiftStart->diffInMinutes($shiftEnd);

        if ($workedMinutes < ($shiftDurationMinutes * 0.5) && !$isEarlyLeave) {
            return;
        }

        $code = match (true) {
            $isEarlyLeave => 'PULANG_CEPAT',
            $isLate => 'TERLAMBAT',
            default => 'HADIR',
        };

        $status = $this->statusRepository->findByCode($code);

        if (!$status) {
            return;
        }

        $this->attendanceRepository->update($attendance, [
            'attendance_status_id'  => $status->id,
            'determination_type'    => 'auto',
        ]);
    }

    protected function shiftWindow($shift, string $workDate): array
    {
        $shiftStart = Carbon::parse("{$workDate} {$shift->start_time->format('H:i')}");
        $shiftEnd = Carbon::parse("{$workDate} {$shift->end_time->format('H:i')}");

        if ($shiftEnd->lessThanOrEqualTo($shiftStart)) {
            $shiftEnd->addDay();
        }

        return [$shiftStart, $shiftEnd];
    }

    public function todaySummary(): array
    {
        $today = Carbon::today()->toDateString();

        return Cache::remember("attendance_summary:{$today}", now()->addMinutes(10), function () use ($today) {
            $statusCounts = $this->employeeService->getEmployeeStatusCounts();
            $totalEmployees = $statusCounts['total'];
            $activeEmployees =  $statusCounts['active'];
            $inactiveEmployees = $statusCounts['inactive'];
            $present = $this->attendanceRepository->countCheckedInForDate($today);
            $onLeave = $this->exceptionRepository->countApprovedForDate($today);
            $absent = max($totalEmployees - $present - $onLeave, 0);

            return [
                'total' => $totalEmployees,
                'aktif' => $activeEmployees,
                'nonaktif' => $inactiveEmployees,
                'present' => $present,
                'on_leave' => $onLeave,
                'absent' => $absent,
            ];
        });
    }

    public function recentToday(int $limit = 10): Collection
    {
        return $this->attendanceRepository->recentForDate(Carbon::today()->toDateString(), $limit);
    }

    public function todayForDisplay(int $employeeId): ?array
    {
        $attendance = $this->findCheckoutableAttendance($employeeId)
            ?? $this->attendanceRepository->findByEmployeeAndDate($employeeId, Carbon::today()->toDateString());

        if (!$attendance) {
            return null;
        }

        $canCheckOut = $attendance->hasCheckedIn()
            && !$attendance->hasCheckedOut()
            && now()->lessThanOrEqualTo($this->checkoutDeadline($attendance));

        return [
            ...$this->toMobileArray($attendance),
            'attendance_id' => $attendance->id,
            'can_check_out' => $canCheckOut,
            'available_action' => $canCheckOut ? 'check-out' : null,
        ];
    }

    public function historyForDisplay(int $employeeId, ?string $startDate = null, ?string $endDate = null): array
    {
        $startDate = $startDate ?? Carbon::today()->subDays(30)->toDateString();
        $endDate = $endDate ?? Carbon::today()->toDateString();

        return $this->attendanceRepository
            ->history($employeeId, $startDate, $endDate)
            ->map(fn(Attendance $attendance) => $this->toMobileArray($attendance))
            ->all();
    }

    protected function toMobileArray(Attendance $attendance): array
    {
        $status = match (true) {
            is_null($attendance->check_in_id) => 'not_checked_in',
            is_null($attendance->check_out_id) => 'checked_in',
            default => 'checked_out',
        };

        return [
            'status'              => $status,
            'work_date'           => $attendance->work_date->toDateString(),
            'shift_name'          => $attendance->shift->name ?? null,
            'check_in_time'       => $attendance->checkIn?->checked_at?->format('H:i'),
            'check_in_photo_url'  => $attendance->checkIn?->photo ? asset('storage/' . $attendance->checkIn->photo) : null,
            'check_out_time'      => $attendance->checkOut?->checked_at?->format('H:i'),
            'check_out_photo_url' => $attendance->checkOut?->photo ? asset('storage/' . $attendance->checkOut->photo) : null,
            'attendance_status'   => $attendance->status->name ?? null,
            'punctuality_label' => match ($attendance->checkIn?->punctuality_status) {
                'ontime' => 'Tepat Waktu',
                'late' => 'Terlambat',
                default => null,
            },
        ];
    }

    public function getCheckInTimesForEmployeesToday(array $employeeIds): array
    {
        return $this->attendanceRepository->getCheckInTimesForEmployeesToday($employeeIds);
    }

    public function getAttendanceIdsForEmployeesToday(array $employeeIds): array
    {
        return $this->attendanceRepository->getAttendanceIdsForEmployeesToday($employeeIds);
    }

    public function getCheckInStatusForEmployeesToday(array $employeeIds, ?array $checkInTimes = null): array
    {
        $statuses = $this->attendanceRepository->getCheckInStatusForEmployeesToday($employeeIds);
        $checkInTimes ??= $this->attendanceRepository->getCheckInTimesForEmployeesToday($employeeIds);
        $shiftStartTimes = $this->attendanceRepository->getShiftStartTimesForEmployeesToday($employeeIds);

        $today = Carbon::today()->toDateString();
        $result = [];

        foreach ($statuses as $employeeId => $status) {
            if ($status === 'ontime') {
                $result[$employeeId] = 'Ontime';
                continue;
            }

            if ($status === 'late') {
                $checkInTime = $checkInTimes[$employeeId] ?? null;
                $shiftStart = $shiftStartTimes[$employeeId] ?? null;

                if (!$checkInTime || !$shiftStart) {
                    $result[$employeeId] = 'Telat';
                    continue;
                }

                $checkedAt = Carbon::parse("{$today} {$checkInTime}");
                $shiftStartAt = Carbon::parse("{$today} {$shiftStart}");

                $diffMinutes = $shiftStartAt->diffInMinutes($checkedAt);
                $hours = intdiv($diffMinutes, 60);
                $minutes = $diffMinutes % 60;

                $result[$employeeId] = $hours > 0
                    ? "Telat {$hours} jam {$minutes} menit"
                    : "Telat {$minutes} menit";

                continue;
            }

            $result[$employeeId] = null;
        }

        return $result;
    }

    public function getCheckOutTimesForEmployeesToday(array $employeeIds): array
    {
        return $this->attendanceRepository->getCheckOutTimesForEmployeesToday($employeeIds);
    }

    public function getMonthlyPersonalSummary(int $employeeId, int $year, int $month): array
    {
        $start = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $monthEnd = $start->copy()->endOfMonth();
        $end = Carbon::today()->lt($monthEnd) ? Carbon::today() : $monthEnd;

        $counts = ['hadir' => 0, 'terlambat' => 0, 'cuti' => 0, 'absen' => 0];

        if ($end->lt($start)) {
            return $counts;
        }

        $attendances = Attendance::where('employee_id', $employeeId)
            ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
            ->with('status')
            ->get()
            ->keyBy(fn($a) => $a->work_date->toDateString());

        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            $dateStr = $date->toDateString();

            if (\Modules\Leave\Models\Holiday::whereDate('date', $date)->exists()) {
                continue;
            }

            $resolved = app(\Modules\Schedule\Contracts\Services\ScheduleServiceInterface::class)
                ->resolveEffectiveShift($employeeId, $date->copy());

            if ($resolved['is_libur'] || !$resolved['shift_id']) {
                continue;
            }

            $attendance = $attendances->get($dateStr);

            if (!$attendance) {
                $counts['absen']++;
                continue;
            }

            $code = $attendance->status->code ?? null;

            match (true) {
                $code === 'CUTI' => $counts['cuti']++,
                $code === 'ABSEN' => $counts['absen']++,
                $code === 'TERLAMBAT' => $counts['terlambat']++,
                default => $counts['hadir']++,
            };
        }

        return $counts;
    }

    public function calculateWorkDuration(?string $checkInAt, ?string $checkOutAt): ?string
    {
        if (!$checkInAt || !$checkOutAt) {
            return null;
        }

        $checkIn = Carbon::parse($checkInAt);
        $checkOut = Carbon::parse($checkOutAt);

        $totalMinutes = $checkIn->diffInMinutes($checkOut);

        $hours = intdiv($totalMinutes, 60);
        $minutes = $totalMinutes % 60;

        return "{$hours} jam {$minutes} menit";
    }
}
