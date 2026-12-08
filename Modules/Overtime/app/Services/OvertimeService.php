<?php

namespace Modules\Overtime\Services;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Overtime\Contracts\Repositories\OvertimeRepositoryInterface;
use Modules\Overtime\Contracts\Services\OvertimeServiceInterface;
use Modules\Overtime\Exceptions\OvertimeActionException;
use Modules\Overtime\Models\OvertimeRequest;

class OvertimeService implements OvertimeServiceInterface
{
    public function __construct(
        protected OvertimeRepositoryInterface $overtimeRepository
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

        if ($this->overtimeRepository->existsForEmployeeOnDate($employeeId, $date->toDateString())) {
            throw new OvertimeActionException('Pengajuan lembur untuk tanggal ini sudah pernah dibuat.');
        }

        if ($data['end_time'] <= $data['start_time']) {
            throw new OvertimeActionException('Jam selesai harus setelah jam mulai.');
        }

        $start = Carbon::createFromFormat('H:i', $data['start_time']);
        $end = Carbon::createFromFormat('H:i', $data['end_time']);
        $storedPaths = [];

        try {
            $request = DB::transaction(function () use ($employeeId, $data, $date, $expiresAt, $start, $end, $attachments, &$storedPaths) {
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

    public function approve(int $id, ?int $processedByEmployeeId, float $amount): OvertimeRequest
    {
        if (! is_finite($amount) || $amount <= 0 || $amount > 9999999999.99) {
            throw new OvertimeActionException('Nominal persetujuan wajib diisi dan harus lebih dari 0.');
        }

        return DB::transaction(function () use ($id, $processedByEmployeeId, $amount) {
            $request = $this->findPendingForProcessing($id);
            $request->update([
                'status' => 'approved',
                'approved_amount' => $amount,
                'processed_by' => $processedByEmployeeId,
                'processed_at' => now(),
                'reject_note' => null,
            ]);

            return $request->fresh(['employee', 'attachments']);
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

            return $request->fresh(['employee', 'attachments']);
        });
    }

    public function exportForAdmin(array $filters): Collection
    {
        return $this->overtimeRepository->adminExport($filters);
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
}
