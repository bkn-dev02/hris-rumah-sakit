<?php

namespace Modules\Schedule\Contracts\Services;

use Illuminate\Http\UploadedFile;
use Carbon\Carbon;
use Modules\Schedule\Models\SpLetter;

interface SpLetterServiceInterface
{
    /**
     * Issue an official SP letter for a candidate ready to be issued.
     * Computes sp_number as count of existing SpLetters for the employee + 1.
     */
    public function issue(int $spCandidateId, UploadedFile $file, int $issuedByEmployeeId): SpLetter;

    /**
     * Create a manual violation record and issue its SP without an attendance candidate.
     */
    public function issueManually(
        int $employeeId,
        int $departmentId,
        Carbon $date,
        string $violationDescription,
        UploadedFile $file,
        int $issuedByEmployeeId
    ): SpLetter;

    /**
     * Get SP history/count for an employee (for the dashboard "SP ke berapa" display).
     */
    public function getHistoryForEmployee(int $employeeId): array;

    public function getMyLetters(int $employeeId): array;

    public function getMyLetterDetail(int $employeeId, int $letterId): SpLetter;

    public function unreadCount(int $employeeId): int;
}
