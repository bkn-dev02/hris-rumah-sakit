<?php

namespace Modules\Schedule\Contracts\Services;

use Carbon\Carbon;
use Modules\Schedule\Models\SpCandidate;

interface SpCandidateServiceInterface
{
    /**
     * Run the compliance check for one employee/date/shift, 30 minutes after shift start.
     * Applies the check order: holiday -> cuti -> emergency attendance -> manual confirmation.
     * A normal check-in within the first 30 minutes prevents an SpCandidate; later check-ins do not.
     * Called by the scheduled command, idempotent per (employee_id, date, shift_id).
     */
    public function runCheck(int $employeeId, Carbon $date, int $shiftId): ?SpCandidate;

    /**
     * Create or update an SpCandidate for a check-in later than the 30-minute grace period.
     * The candidate is moved to pending_decision for HRD review.
     */
    public function handleLateCheckin(int $employeeId, Carbon $date, int $shiftId, Carbon $checkedInAt): void;

    /**
     * HRD decision on a pending_decision candidate: issue SP or cancel it.
     */
    public function decide(int $spCandidateId, bool $issueSp, int $decidedByEmployeeId, ?string $note): SpCandidate;

    /**
     * Record a manual confirmation (before or after an SpCandidate exists) that cancels/prevents SP.
     */
    public function recordManualConfirmation(int $employeeId, Carbon $date, int $shiftId, string $note, int $confirmedByEmployeeId, ?int $spCandidateId = null): void;

    public function getForDepartment(int $departmentId, ?string $status = null);

    public function getAll(?string $status = null);

    public function find(int $id): ?SpCandidate;
}
