<?php

namespace Modules\Overtime\Contracts\Services;

use Illuminate\Support\Collection;
use Modules\Overtime\Models\OvertimeRequest;

interface OvertimeServiceInterface
{
    public function listForEmployeeInMonth(int $employeeId, string $periodMonth): Collection;

    public function submitForEmployee(int $employeeId, array $data, array $attachments): OvertimeRequest;

    public function findForEmployee(int $employeeId, int $id): ?OvertimeRequest;

    public function adminList(array $filters): array;

    public function hasUnseenSubmissions(): bool;

    public function markSubmissionsSeen(): void;

    public function adminFind(int $id): ?OvertimeRequest;

    public function approve(int $id, ?int $processedByEmployeeId, float $ratePerHour, ?string $rounding = null): OvertimeRequest;

    public function reject(int $id, ?int $processedByEmployeeId, string $note): OvertimeRequest;

    public function exportForAdmin(array $filters): Collection;
}
