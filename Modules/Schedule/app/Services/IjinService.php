<?php

namespace Modules\Schedule\Services;

use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\Attendance\Models\Attendance;
use Modules\Leave\Models\Holiday;
use Modules\Master\Models\Employee;
use Modules\Master\Models\Shift;
use Modules\Schedule\Contracts\Repositories\IjinRequestRepositoryInterface;
use Modules\Schedule\Contracts\Repositories\ScheduleChangeNotificationRepositoryInterface;
use Modules\Schedule\Contracts\Repositories\ScheduleRepositoryInterface;
use Modules\Schedule\Contracts\Services\IjinServiceInterface;
use Modules\Schedule\Contracts\Services\ScheduleServiceInterface;
use Modules\Schedule\Exceptions\IjinException;
use Modules\Schedule\Models\IjinRequest;
use Modules\Schedule\Models\Schedule;
use Modules\Security\Models\User;
use Modules\Security\Services\NotificationService;

class IjinService implements IjinServiceInterface
{
    public function __construct(
        protected IjinRequestRepositoryInterface $ijinRepository,
        protected ScheduleChangeNotificationRepositoryInterface $notificationRepository,
        protected ScheduleRepositoryInterface $scheduleRepository,
        protected ScheduleServiceInterface $scheduleService,
        protected NotificationService $notifications,
    ) {}

    public function optionsForEmployee(int $employeeId, int $year, int $month): array
    {
        $start = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $schedules = $this->scheduleRepository->getForEmployeeAndDateRange(
            $employeeId,
            $start,
            $start->copy()->endOfMonth()
        );

        return [
            'work' => $schedules->filter(fn($schedule) => $schedule->type === 'kerja' && $schedule->date->gt(Carbon::today()))->values(),
            'libur' => $schedules->filter(fn($schedule) => $schedule->isLibur() && $schedule->date->gt(Carbon::today()))->values(),
        ];
    }

    public function submit(int $employeeId, int $targetScheduleId, int $replacementScheduleId, ?string $reason): IjinRequest
    {
        return DB::transaction(function () use ($employeeId, $targetScheduleId, $replacementScheduleId, $reason) {
            $employee = Employee::query()->find($employeeId);

            if (! $employee || ! $employee->is_active) {
                throw new IjinException('Akun pegawai tidak aktif.');
            }

            $target = Schedule::query()->whereKey($targetScheduleId)->where('employee_id', $employeeId)->first();
            $replacement = Schedule::query()->whereKey($replacementScheduleId)->where('employee_id', $employeeId)->first();

            if (! $target || $target->type !== 'kerja' || ! $target->shift_id) {
                throw new IjinException('Hari tujuan harus jadwal kerja Anda.');
            }

            if (! $replacement || ! $replacement->isLibur()) {
                throw new IjinException('Hari pengganti harus jadwal libur Anda.');
            }

            if ($target->date->format('Y-m') !== $replacement->date->format('Y-m')) {
                throw new IjinException('Hari tujuan dan hari pengganti harus dalam bulan yang sama.');
            }

            $today = Carbon::today();
            if ($target->date->lte($today) || $replacement->date->lte($today)) {
                throw new IjinException('Hari tujuan dan hari pengganti harus setelah hari ini.');
            }

            if ($replacement->date->isSameDay($target->date)) {
                throw new IjinException('Hari tujuan dan hari pengganti tidak boleh sama.');
            }

            if ($replacement->date->lte($target->date)) {
                throw new IjinException('Hari pengganti harus setelah hari tujuan.');
            }

            if (Holiday::query()->whereDate('date', $replacement->date->toDateString())->exists()) {
                throw new IjinException('Hari pengganti tidak boleh hari libur nasional.');
            }

            if ($this->ijinRepository->existsActiveAnchoredTo($employeeId, $target->date)) {
                throw new IjinException('Anda sudah memiliki pengajuan ijin aktif dalam satu bulan dari tanggal tujuan tersebut.');
            }

            foreach ([$target->date, $replacement->date] as $date) {
                if (Attendance::query()->where('employee_id', $employeeId)->whereDate('work_date', $date->toDateString())->exists()) {
                    throw new IjinException('Tanggal tersebut sudah memiliki data presensi.');
                }
            }

            return $this->ijinRepository->create([
                'employee_id' => $employeeId,
                'target_schedule_id' => $target->id,
                'replacement_schedule_id' => $replacement->id,
                'target_date' => $target->date->toDateString(),
                'replacement_date' => $replacement->date->toDateString(),
                'status' => 'pending',
                'reason' => $reason,
            ]);
        });
    }

    public function approve(int $requestId, int $approverUserId, int $replacementShiftId): IjinRequest
    {
        return DB::transaction(function () use ($requestId, $approverUserId, $replacementShiftId) {
            $request = IjinRequest::query()->whereKey($requestId)->lockForUpdate()->first();

            if (! $request) {
                throw new ModelNotFoundException('Pengajuan ijin tidak ditemukan.');
            }

            if (! $request->isPending()) {
                throw new IjinException('Pengajuan ini sudah diproses sebelumnya.');
            }

            $shift = Shift::query()->find($replacementShiftId);
            if (! $shift) {
                throw new IjinException('Shift pengganti tidak ditemukan.');
            }

            $target = Schedule::query()->whereKey($request->target_schedule_id)->lockForUpdate()->first();
            $replacement = Schedule::query()->whereKey($request->replacement_schedule_id)->lockForUpdate()->first();

            if (! $target || $target->type !== 'kerja') {
                throw new IjinException('Jadwal hari tujuan sudah berubah dan tidak lagi jadwal kerja.');
            }

            if (! $replacement || ! $replacement->isLibur()) {
                throw new IjinException('Jadwal hari pengganti sudah berubah dan tidak lagi jadwal libur.');
            }

            $today = Carbon::today();
            if ($target->date->lte($today) || $replacement->date->lte($today)) {
                throw new IjinException('Hari tujuan dan hari pengganti harus setelah tanggal persetujuan.');
            }

            if ($replacement->date->lte($target->date)) {
                throw new IjinException('Hari pengganti harus setelah hari tujuan.');
            }

            if (Holiday::query()->whereDate('date', $replacement->date->toDateString())->exists()) {
                throw new IjinException('Hari pengganti tidak boleh hari libur nasional.');
            }

            foreach ([$target, $replacement] as $schedule) {
                $hasAttendance = Attendance::query()
                    ->where('employee_id', $request->employee_id)
                    ->whereDate('work_date', $schedule->date->toDateString())
                    ->exists();

                if ($hasAttendance || $schedule->dailyReport()->exists()) {
                    throw new IjinException('Tanggal tersebut sudah memiliki presensi atau laporan harian.');
                }
            }

            $approverEmployeeId = User::query()->find($approverUserId)?->employee?->id;

            $this->scheduleService->assign(
                employeeId: $request->employee_id,
                date: $target->date->copy(),
                type: 'libur',
                shiftId: null,
                createdByEmployeeId: $approverEmployeeId,
                actorUserId: $approverUserId,
            );
            $this->scheduleService->assign(
                employeeId: $request->employee_id,
                date: $replacement->date->copy(),
                type: 'kerja',
                shiftId: $replacementShiftId,
                createdByEmployeeId: $approverEmployeeId,
                actorUserId: $approverUserId,
            );

            $request = $this->ijinRepository->update($request, [
                'status' => 'approved',
                'replacement_shift_id' => $replacementShiftId,
                'approved_by' => $approverUserId,
                'approved_at' => now(),
            ]);

            $this->notifyDepartmentHeads($request);
            $this->notifyRequesterApproved($request);

            return $request->fresh([
                'employee',
                'targetSchedule.shift',
                'replacementSchedule',
                'replacementShift',
                'approver',
            ]);
        });
    }

    public function reject(int $requestId, int $approverUserId, string $reason): IjinRequest
    {
        return DB::transaction(function () use ($requestId, $approverUserId, $reason) {
            $request = IjinRequest::query()->whereKey($requestId)->lockForUpdate()->first();

            if (! $request) {
                throw new ModelNotFoundException('Pengajuan ijin tidak ditemukan.');
            }

            if (! $request->isPending()) {
                throw new IjinException('Pengajuan ini sudah diproses sebelumnya.');
            }

            return $this->ijinRepository->update($request, [
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'approved_by' => $approverUserId,
                'approved_at' => now(),
            ]);
        });
    }

    public function paginateForManagement(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->ijinRepository->paginate($perPage, $filters);
    }

    public function myRequests(int $employeeId): Collection
    {
        return $this->ijinRepository->forEmployee($employeeId);
    }

    public function findForEmployee(int $employeeId, int $requestId): ?IjinRequest
    {
        return $this->ijinRepository->findForEmployee($employeeId, $requestId);
    }

    public function unreadNotificationsFor(int $userId): Collection
    {
        return $this->notificationRepository->unreadForUser($userId);
    }

    public function markNotificationsRead(int $userId): void
    {
        $this->notificationRepository->markAllReadForUser($userId);
    }

    protected function notifyDepartmentHeads(IjinRequest $request): void
    {
        $department = $request->employee?->currentDepartment();

        if (! $department) {
            return;
        }

        $recipientIds = User::query()
            ->whereHas('roles', fn($query) => $query->whereIn('code', ['kepala_ruangan', 'kepala_unit']))
            ->whereHas('employee.placements', fn($query) => $query->active()->where('department_id', $department->id))
            ->where('id', '!=', $request->employee->user_id)
            ->pluck('id')
            ->all();

        $this->notificationRepository->createForUsers($request, $recipientIds);
    }

    protected function notifyRequesterApproved(IjinRequest $request): void
    {
        $userId = $request->employee?->user_id;
        if (! $userId) {
            return;
        }

        $this->notifications->notifyAfterCommit(
            userId: $userId,
            type: 'schedule_change_approved',
            title: 'Izin/Tukar Jadwal Disetujui',
            message: 'Permohonan izin/tukar jadwal Anda telah disetujui HRD.',
            referenceType: 'ijin_request',
            referenceId: $request->id,
            data: [
                'ijin_request_id' => $request->id,
                'target_date' => $request->target_date?->format('Y-m-d'),
                'replacement_date' => $request->replacement_date?->format('Y-m-d'),
                'status' => 'approved',
            ],
            dedupeKey: 'schedule_change_approved:' . $request->id
        );
    }
}
