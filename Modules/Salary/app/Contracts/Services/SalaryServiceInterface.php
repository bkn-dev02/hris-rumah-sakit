<?php

namespace Modules\Salary\Contracts\Services;

use Illuminate\Support\Collection;
use Modules\Master\Models\Employee;
use Modules\Salary\Models\SalarySlip;

interface SalaryServiceInterface
{
    public function employeesForPeriod(string $period, ?int $departmentId = null): array;

    public function activeDepartments(): Collection;

    public function employeeSetup(int $employeeId): Employee;

    public function allowanceTypes(bool $activeOnly = false): Collection;

    public function deductionTypes(bool $activeOnly = false): Collection;

    public function createAllowanceType(array $data): void;

    public function toggleAllowanceType(int $id): void;

    public function createDeductionType(array $data): void;

    public function toggleDeductionType(int $id): void;

    public function recordSalaryChange(int $employeeId, float $amount, ?int $recordedBy, ?string $note): string;

    public function recordAllowanceChange(int $employeeId, int $typeId, string $action, ?float $amount, ?int $recordedBy, ?string $note): string;

    public function createOrRefreshDraft(int $employeeId, string $period, ?int $preparedBy): SalarySlip;

    public function addDeduction(int $slipId, int $typeId, float $amount, string $note): SalarySlip;

    public function removeDeduction(int $slipId, int $itemId): SalarySlip;

    public function publish(int $slipId, ?int $publishedBy): SalarySlip;

    public function addAdjustment(int $slipId, float $amount, string $note, ?int $recordedBy): SalarySlip;

    public function findSlip(int $slipId): ?SalarySlip;

    public function publishedForEmployee(int $employeeId, string $period): ?SalarySlip;

    public function publishedSlipByIdForEmployee(int $employeeId, int $slipId): ?SalarySlip;

    public function publishedSlipsForEmployee(int $employeeId): Collection;
}
