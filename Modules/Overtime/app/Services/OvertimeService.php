<?php

namespace Modules\Overtime\Services;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Attendance\Contracts\Repositories\AttendanceRepositoryInterface;
use Modules\Master\Models\Employee;
use Modules\Overtime\Contracts\Repositories\OvertimeRepositoryInterface;
use Modules\Overtime\Contracts\Services\OvertimeServiceInterface;
use Modules\Overtime\Exceptions\OvertimeActionException;
use Modules\Overtime\Models\OvertimeRequest;
use Modules\Schedule\Contracts\Repositories\ScheduleRepositoryInterface;
use Modules\Security\Services\NotificationService;

class OvertimeService implements OvertimeServiceInterface
{
    public function __construct(
        protected OvertimeRepositoryInterface $overtimeRepository,
        protected ScheduleRepositoryInterface $scheduleRepository,
        protected AttendanceRepositoryInterface $attendanceRepository,
        protected NotificationService $notifications,
    ) {}

    public function listForEmployeeInMonth(int $employeeId, string $periodMonth): Collection
    {
        return $this->overtimeRepository->listForEmployeeInMonth($employeeId, $periodMonth);
    }

    public function submitForEmployee(int $employeeId, array $data, array $attachments): OvertimeRequest
    {
        $date = Carbon::createFromFormat('!Y-m-d', $data['date']);

        if ($date->greaterThan(today())) {
            throw new OvertimeActionException('Tanggal lembur tidak boleh di masa depan.');
        }

        $expiresAt = $date->copy()
            ->endOfMonth()
            ->addDays(5)
            ->setTime(23, 59, 59);

        if ($expiresAt->isPast()) {
            throw new OvertimeActionException('Batas pengajuan lembur untuk tanggal ini sudah lewat');
        }

        if ($data['end_time'] <= $data['start_time']) {
            throw new OvertimeActionException('Jam selesai harus setelah jam mulai.');
        }

        $start = Carbon::createFromFormat('H:i', $data['start_time']);
        $end = Carbon::createFromFormat('H:i', $data['end_time']);

        $schedule = $this->scheduleRepository->findByEmployeeAndDate($employeeId, $date);
        if (! $schedule || $schedule->isLibur() || ! $schedule->shift?->end_time) {
            throw new OvertimeActionException('Anda tidak memiliki jadwal di tanggal lembur yang anda ajukan');
        }

        $scheduleEnd = Carbon::parse($schedule->shift->end_time)->format('H:i');
        if ($data['start_time'] < $scheduleEnd) {
            throw new OvertimeActionException('Jam lembur yang anda klaim masih jam kerja');
        }

        $attendance = $this->attendanceRepository->findByEmployeeAndDate($employeeId, $date->toDateString());
        $checkoutTime = $attendance?->checkOut?->checked_at?->copy()->seconds(0)->format('H:i');
        if (! $checkoutTime || $data['end_time'] > $checkoutTime) {
            throw new OvertimeActionException('Jumlah jam yang anda ajukan tidak sesuai dengan jadwal presensi anda');
        }

        $storedPaths = [];

        try {
            $request = DB::transaction(function () use ($employeeId, $data, $date, $expiresAt, $start, $end, $attachments, &$storedPaths) {
                Employee::query()->whereKey($employeeId)->lockForUpdate()->first();

                if ($this->overtimeRepository->existsForEmployeeOnDate($employeeId, $date->toDateString(), ['pending', 'approved'])) {
                    throw new OvertimeActionException('Pengajuan lembur untuk tanggal ini sudah pernah dibuat.');
                }

                $request = $this->overtimeRepository->create([
                    'employee_id' => $employeeId,
                    'overtime_date' => $date->toDateString(),
                    'start_time' => $data['start_time'],
                    'end_time' => $data['end_time'],
                    'duration_minutes' => (int) $start->diffInMinutes($end),
                    'reason' => trim($data['reason']),
                    'period_month' => $date->format('Y-m'),
                    'status' => 'pending',
                    'expires_at' => $expiresAt,
                ]);

                foreach ($attachments as $file) {
                    if (! $file instanceof UploadedFile) {
                        continue;
                    }

                    $path = $file->store('overtime/'.$request->id, 'public');

                    if (! $path) {
                        throw new \RuntimeException('Bukti lembur gagal disimpan.');
                    }

                    $storedPaths[] = $path;
                    $this->overtimeRepository->createAttachment([
                        'overtime_request_id' => $request->id,
                        'file_path' => $path,
                        'file_name' => $file->getClientOriginalName(),
                        'mime_type' => $file->getMimeType(),
                    ]);
                }

                return $request;
            });
        } catch (QueryException $exception) {
            foreach ($storedPaths as $path) {
                Storage::disk('public')->delete($path);
            }

            if ($this->isDuplicateSubmissionException($exception)) {
                throw new OvertimeActionException('Pengajuan lembur untuk tanggal ini sudah pernah dibuat.');
            }

            throw $exception;
        } catch (\Throwable $exception) {
            foreach ($storedPaths as $path) {
                Storage::disk('public')->delete($path);
            }

            throw $exception;
        }

        return $this->overtimeRepository->findForEmployee($employeeId, $request->id)
            ?? throw new ModelNotFoundException('Pengajuan lembur tidak ditemukan.');
    }

    public function findForEmployee(int $employeeId, int $id): ?OvertimeRequest
    {
        return $this->overtimeRepository->findForEmployee($employeeId, $id);
    }

    public function adminList(array $filters): array
    {
        return [
            'requests' => $this->overtimeRepository->adminList($filters),
            'counts' => $this->overtimeRepository->adminCounts($filters),
        ];
    }

    public function hasUnseenSubmissions(): bool
    {
        $latestSubmissionId = OvertimeRequest::query()->max('id');

        return $latestSubmissionId !== null
            && $latestSubmissionId > session('last_seen_overtime_submission_id', 0);
    }

    public function markSubmissionsSeen(): void
    {
        $latestSubmissionId = OvertimeRequest::query()->max('id');

        session([
            'last_seen_overtime_submission_id' => $latestSubmissionId
                ?? session('last_seen_overtime_submission_id', 0),
        ]);
    }

    public function adminFind(int $id): ?OvertimeRequest
    {
        return $this->overtimeRepository->adminFind($id);
    }

    public function approve(int $id, ?int $processedByEmployeeId, float $ratePerHour, ?string $rounding = null): OvertimeRequest
    {
        if (! is_finite($ratePerHour) || $ratePerHour <= 0 || $ratePerHour > 9999999999.99) {
            throw new OvertimeActionException('Nominal lembur per jam wajib diisi dan harus lebih dari 0.');
        }

        return DB::transaction(function () use ($id, $processedByEmployeeId, $ratePerHour, $rounding) {
            $request = $this->findPendingForProcessing($id);
            $payableHours = $this->calculatePayableHours((int) $request->duration_minutes, $rounding);
            $amount = round($payableHours * $ratePerHour, 2);

            if ($amount <= 0 || $amount > 9999999999.99) {
                throw new OvertimeActionException('Nominal persetujuan melebihi batas yang diperbolehkan.');
            }

            $request->update([
                'status' => 'approved',
                'approved_amount' => $amount,
                'processed_by' => $processedByEmployeeId,
                'processed_at' => now(),
                'reject_note' => null,
            ]);

            $fresh = $request->fresh(['employee.user', 'attachments']);
            $this->notifyOvertimeDecision($fresh, 'approved');
            return $fresh;
        });
    }

    public function reject(int $id, ?int $processedByEmployeeId, string $note): OvertimeRequest
    {
        $note = trim($note);

        if ($note === '') {
            throw new OvertimeActionException('Catatan penolakan wajib diisi.');
        }

        return DB::transaction(function () use ($id, $processedByEmployeeId, $note) {
            $request = $this->findPendingForProcessing($id);
            $request->update([
                'status' => 'rejected',
                'reject_note' => $note,
                'approved_amount' => null,
                'processed_by' => $processedByEmployeeId,
                'processed_at' => now(),
            ]);

            $fresh = $request->fresh(['employee.user', 'attachments']);
            $this->notifyOvertimeDecision($fresh, 'rejected');
            return $fresh;
        });
    }

    public function exportForAdmin(array $filters): Collection
    {
        return $this->overtimeRepository->adminExport($filters);
    }

    protected function calculatePayableHours(int $durationMinutes, ?string $rounding): float
    {
        $cappedMinutes = min(max($durationMinutes, 0), 8 * 60);
        $hours = intdiv($cappedMinutes, 60);
        $remainingMinutes = $cappedMinutes % 60;

        if ($remainingMinutes > 0) {
            if (! in_array($rounding, ['down', 'up'], true)) {
                throw new OvertimeActionException('Pilih pembulatan jam lembur (1 jam atau 2 jam) sebelum menghitung nominal.');
            }

            $hours += $rounding === 'up' ? 1 : 0;
        }

        $hours = min(max($hours, 0), 8);

        if ($hours <= 0) {
            throw new OvertimeActionException('Durasi lembur tidak valid.');
        }

        return (float) $hours;
    }

    protected function findPendingForProcessing(int $id): OvertimeRequest
    {
        $request = $this->overtimeRepository->findForUpdate($id);

        if (! $request) {
            throw new OvertimeActionException('Pengajuan lembur tidak ditemukan.');
        }

        if ($request->getRawOriginal('status') !== 'pending') {
            throw new OvertimeActionException('Hanya pengajuan lembur berstatus menunggu yang dapat diproses.');
        }

        if ($request->expires_at?->isPast()) {
            throw new OvertimeActionException('Pengajuan lembur sudah kadaluarsa dan tidak dapat diproses.');
        }

        return $request;
    }

    protected function isDuplicateSubmissionException(QueryException $exception): bool
    {
        // MySQL duplicate entry / PostgreSQL unique violation / SQLite unique constraint
        return in_array((string) $exception->getCode(), ['23000', '23505', '19'], true);
    }

    protected function notifyOvertimeDecision(OvertimeRequest $request, string $status): void
    {
        $userId = $request->employee?->user_id;
        if (! $userId) {
            return;
        }

        $isApproved = $status === 'approved';
        $this->notifications->notifyAfterCommit(
            userId: $userId,
            type: $isApproved ? 'overtime_approved' : 'overtime_rejected',
            title: $isApproved ? 'Lembur Disetujui' : 'Lembur Ditolak',
            message: $isApproved
                ? 'Pengajuan lembur Anda telah disetujui.'
                : 'Pengajuan lembur Anda ditolak.',
            referenceType: 'overtime_request',
            referenceId: $request->id,
            data: [
                'overtime_request_id' => $request->id,
                'status' => $status,
                'date' => $request->overtime_date?->format('Y-m-d'),
            ],
            dedupeKey: ($isApproved ? 'overtime_approved:' : 'overtime_rejected:') . $request->id
        );
    }
}
