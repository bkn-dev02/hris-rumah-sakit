<?php

namespace Modules\Attendance\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;

use Modules\Attendance\Contracts\Repositories\CheckInRepositoryInterface;
use Modules\Attendance\Contracts\Services\CheckInServiceInterface;
use Modules\Attendance\Models\CheckIn;
use Modules\Master\Models\Employee;
use Modules\Attendance\Models\Attendance;
use Modules\Security\Services\NotificationService;


class CheckInService implements CheckInServiceInterface
{
    public function __construct(protected CheckInRepositoryInterface $repository,
        protected NotificationService $notifications,) {}

    public function findById(int $id): CheckIn
    {
        $checkIn = $this->repository->findById($id);

        if (! $checkIn) {
            throw new ModelNotFoundException('Check-in tidak ditemukan.');
        }

        return $checkIn;
    }

    public function create(array $data): CheckIn
    {
        return $this->repository->create($data);
    }

    public function update(int $id, array $data): CheckIn
    {
        $checkIn = $this->findById($id);

        $this->repository->update($checkIn, $data);

        return $checkIn->fresh();
    }

    public function delete(int $id): bool
    {
        $checkIn = $this->findById($id);

        return $this->repository->delete($checkIn);
    }

    public function findByEmployeeAndDate(int $employeeId, string $workDate): ?CheckIn
    {
        return $this->repository->findByEmployeeAndDate($employeeId, $workDate);
    }

    public function createEmergency(array $data): CheckIn
    {
        $existingAttendance = Attendance::where('employee_id', $data['employee_id'])
            ->whereDate('work_date', today())
            ->exists();

        if ($existingAttendance) {
            throw new \RuntimeException('Tidak dapat membuat presensi darurat karena sudah ada presensi untuk hari ini.');
        }

        $data['type'] = 'emergency';
        $data['emergency_status'] = 'pending';
        $data['location_id'] = null;
        $data['distance_meters'] = null;

        return $this->repository->create($data);
    }

    public function decideEmergency(int $checkInId, Employee $hrApprover, bool $approve, ?string $note = null): CheckIn
    {
        $checkIn = $this->findById($checkInId);

        if ($checkIn->type !== 'emergency' || $checkIn->emergency_status !== 'pending') {
            throw new \RuntimeException('Presensi darurat tidak ditemukan atau sudah diproses.');
        }

        $this->repository->update($checkIn, [
            'emergency_status' => $approve ? 'approved' : 'rejected',
            'emergency_decided_by' => $hrApprover->id,
            'emergency_decided_at' => now(),
            'emergency_decision_note' => $note,
        ]);

        $fresh = $checkIn->fresh('employee.user');
        $this->notifyEmergencyDecision($fresh, $approve ? 'approved' : 'rejected');

        return $fresh;
    }

    public function pendingEmergencies(): Collection
    {
        return CheckIn::query()
            ->pendingEmergency()
            ->with(['employee'])
            ->orderByDesc('checked_at')
            ->get();
    }

    public function hasUnseenEmergency(): bool
    {
        $latestPendingId = CheckIn::query()
            ->pendingEmergency()
            ->max('id');

        if (! $latestPendingId) {
            return false;
        }

        $lastSeenId = session('last_seen_emergency_id', 0);

        return $latestPendingId > $lastSeenId;
    }

    public function markEmergencySeen(): void
    {
        $latestPendingId = CheckIn::query()
            ->pendingEmergency()
            ->max('id');

        session(['last_seen_emergency_id' => $latestPendingId ?? session('last_seen_emergency_id', 0)]);
    }

    public function myEmergencyToday(int $employeeId): ?CheckIn
    {
        return $this->repository->findTodayByEmployeeAndType($employeeId, 'emergency');
    }

    public function findMyEmergency(int $id, int $employeeId): CheckIn
    {
        $checkIn = $this->repository->findById($id);

        if (! $checkIn || $checkIn->type !== 'emergency' || $checkIn->employee_id !== $employeeId) {
            throw new ModelNotFoundException('Presensi darurat tidak ditemukan.');
        }

        return $checkIn;
    }

    public function myEmergencyHistory(int $employeeId): Collection
    {
        return $this->repository->allByEmployeeAndType($employeeId, 'emergency');
    }

    public function getEmergencyHistory(?int $departmentId, ?string $status, int $perPage = 15)
    {
        return $this->repository->getEmergencyHistory($departmentId, $status, $perPage);
    }

    protected function notifyEmergencyDecision(CheckIn $checkIn, string $status): void
    {
        $userId = $checkIn->employee?->user_id;
        if (! $userId) {
            return;
        }

        $isApproved = $status === 'approved';
        $this->notifications->notifyAfterCommit(
            userId: $userId,
            type: $isApproved ? 'emergency_attendance_approved' : 'emergency_attendance_rejected',
            title: $isApproved ? 'Presensi Darurat Disetujui' : 'Presensi Darurat Ditolak',
            message: $isApproved
                ? 'Pengajuan presensi darurat Anda telah disetujui.'
                : 'Pengajuan presensi darurat Anda ditolak.',
            referenceType: 'check_in',
            referenceId: $checkIn->id,
            data: [
                'check_in_id' => $checkIn->id,
                'status' => $status,
            ],
            dedupeKey: ($isApproved ? 'emergency_attendance_approved:' : 'emergency_attendance_rejected:') . $checkIn->id
        );
    }
}
