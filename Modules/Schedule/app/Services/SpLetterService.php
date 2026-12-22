<?php

namespace Modules\Schedule\Services;

use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;
use Modules\Schedule\Contracts\Repositories\SpCandidateRepositoryInterface;
use Modules\Schedule\Contracts\Repositories\SpLetterRepositoryInterface;
use Modules\Schedule\Contracts\Services\SpLetterServiceInterface;
use Modules\Schedule\Models\SpCandidate;
use Modules\Schedule\Models\SpLetter;
use Modules\Master\Models\Employee;
use Modules\Security\Services\NotificationService;

class SpLetterService implements SpLetterServiceInterface
{
    public function __construct(
        protected SpLetterRepositoryInterface $spLetterRepository,
        protected SpCandidateRepositoryInterface $spCandidateRepository,
        protected NotificationService $notifications,
    ) {}

    public function issue(int $spCandidateId, UploadedFile $file, int $issuedByEmployeeId): SpLetter
    {
        $spCandidate = $this->spCandidateRepository->find($spCandidateId);
        if (! $spCandidate) {
            throw new ModelNotFoundException('Kandidat SP tidak ditemukan.');
        }
        if ($spCandidate->status !== 'candidate' || $spCandidate->spLetter()->exists()) {
            throw ValidationException::withMessages([
                'file' => 'Kandidat ini sudah tidak dapat diterbitkan sebagai SP.',
            ]);
        }

        $path = $this->storeLetterFile($file);

        try {
            return DB::transaction(
                fn() => $this->createLetter($spCandidate, $path, $issuedByEmployeeId)
            );
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($path);
            throw $exception;
        }
    }

    public function issueManually(
        int $employeeId,
        int $departmentId,
        Carbon $date,
        string $violationDescription,
        UploadedFile $file,
        int $issuedByEmployeeId
    ): SpLetter {
        $path = $this->storeLetterFile($file);

        try {
            return DB::transaction(function () use (
                $employeeId,
                $departmentId,
                $date,
                $violationDescription,
                $path,
                $issuedByEmployeeId
            ): SpLetter {
                $candidate = $this->spCandidateRepository->create([
                    'employee_id' => $employeeId,
                    'date' => $date->toDateString(),
                    'shift_id' => null,
                    'department_id' => $departmentId,
                    'source' => 'manual',
                    'violation_description' => $violationDescription,
                    'status' => 'candidate',
                    'detected_at' => now(),
                ]);

                return $this->createLetter($candidate, $path, $issuedByEmployeeId);
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($path);
            throw $exception;
        }
    }

    protected function storeLetterFile(UploadedFile $file): string
    {
        $path = Storage::disk('public')->put('sp-letters', $file);

        if (! $path) {
            throw new RuntimeException('Gagal menyimpan file surat SP.');
        }

        return $path;
    }

    protected function createLetter(SpCandidate $candidate, string $path, int $issuedByEmployeeId): SpLetter
    {
        $candidate = SpCandidate::query()
            ->lockForUpdate()
            ->findOrFail($candidate->id);

        if ($candidate->status !== 'candidate' || $candidate->spLetter()->exists()) {
            throw ValidationException::withMessages([
                'file' => 'Kandidat ini sudah tidak dapat diterbitkan sebagai SP.',
            ]);
        }

        Employee::withTrashed()
            ->whereKey($candidate->employee_id)
            ->lockForUpdate()
            ->firstOrFail();

        $letter = $this->spLetterRepository->create([
            'sp_candidate_id' => $candidate->id,
            'employee_id' => $candidate->employee_id,
            'file_path' => $path,
            'sp_number' => $this->spLetterRepository->countForEmployee($candidate->employee_id) + 1,
            'issued_by' => $issuedByEmployeeId,
            'issued_at' => now(),
        ]);

        $this->spCandidateRepository->update($candidate, [
            'status' => 'resolved_issued',
        ]);

        $this->notifySpIssued($letter);

        return $letter;
    }

    protected function notifySpIssued(SpLetter $letter): void
    {
        $employee = Employee::withTrashed()->find($letter->employee_id);
        $userId = $employee?->user_id;
        if (! $userId) {
            return;
        }

        $this->notifications->notifyAfterCommit(
            userId: $userId,
            type: 'sp_issued',
            title: 'Surat Peringatan Diterbitkan',
            message: 'Anda menerima surat peringatan (SP ke-'.$letter->sp_number.'). Silakan cek detail SP Anda.',
            referenceType: 'sp_letter',
            referenceId: $letter->id,
            data: [
                'sp_number' => $letter->sp_number,
                'issued_at' => $letter->issued_at?->toIso8601String(),
            ],
            dedupeKey: 'sp_issued:'.$letter->id
        );
    }

    public function getHistoryForEmployee(int $employeeId): array
    {
        return $this->spLetterRepository->getHistoryForEmployee($employeeId)->toArray();
    }

    public function getMyLetters(int $employeeId): array
    {
        return $this->spLetterRepository->getForEmployee($employeeId)->toArray();
    }

    public function getMyLetterDetail(int $employeeId, int $letterId): SpLetter
    {
        $letter = $this->spLetterRepository->find($letterId);

        if (!$letter || $letter->employee_id !== $employeeId) {
            throw new ModelNotFoundException('Surat SP tidak ditemukan.');
        }

        return $this->spLetterRepository->markViewed($letter);
    }

    public function unreadCount(int $employeeId): int
    {
        return $this->spLetterRepository->unreadCountForEmployee($employeeId);
    }
}
