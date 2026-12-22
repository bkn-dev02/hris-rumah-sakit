<?php

namespace Modules\Salary\Services;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Master\Models\Department;
use Modules\Master\Models\Employee;
use Modules\Overtime\Models\OvertimeRequest;
use Modules\Salary\Contracts\Services\SalaryServiceInterface;
use Modules\Salary\Exceptions\SalaryActionException;
use Modules\Salary\Models\SalaryAllowanceChange;
use Modules\Salary\Models\SalaryAllowanceType;
use Modules\Salary\Models\SalaryDeductionType;
use Modules\Salary\Models\SalaryHistory;
use Modules\Salary\Models\SalarySlip;
use Modules\Salary\Models\SalarySlipAdjustment;
use Modules\Security\Services\NotificationService;

class SalaryService implements SalaryServiceInterface
{
    public function __construct(protected NotificationService $notifications) {}

    public function employeesForPeriod(string $period, ?int $departmentId = null): array
    {
        $this->assertPeriod($period);
        $employeeQuery = Employee::query()
            ->where('is_active', true)
            ->with(['placements.department', 'placements.position'])
            ->orderByName();

        if ($departmentId !== null) {
            $employeeQuery->whereHas('placements', fn ($query) => $query
                ->active()
                ->where('department_id', $departmentId));
        }

        $employees = $employeeQuery->get();
        $slips = SalarySlip::query()
            ->where('period_month', $period)
            ->with(['items', 'adjustments'])
            ->get()
            ->keyBy('employee_id');

        return [
            'employees' => $employees,
            'slips' => $slips,
        ];
    }

    public function activeDepartments(): Collection
    {
        return Department::query()
            ->active()
            ->orderBy('name')
            ->get();
    }

    public function employeeSetup(int $employeeId): Employee
    {
        return Employee::query()
            ->with([
                'salaryHistories' => fn ($query) => $query->orderByDesc('effective_from')->orderByDesc('id'),
                'salaryAllowanceChanges.allowanceType',
                'salaryAllowanceChanges.recorder',
            ])
            ->findOrFail($employeeId);
    }

    public function allowanceTypes(bool $activeOnly = false): Collection
    {
        $query = SalaryAllowanceType::query()->orderBy('name');

        if ($activeOnly) {
            $query->where('is_active', true);
        }

        return $query->get();
    }

    public function deductionTypes(bool $activeOnly = false): Collection
    {
        $query = SalaryDeductionType::query()->orderBy('name');

        if ($activeOnly) {
            $query->where('is_active', true);
        }

        return $query->get();
    }

    public function createAllowanceType(array $data): void
    {
        SalaryAllowanceType::query()->create([
            'code' => strtolower(trim($data['code'])),
            'name' => trim($data['name']),
            'is_active' => true,
        ]);
    }

    public function toggleAllowanceType(int $id): void
    {
        $type = SalaryAllowanceType::query()->findOrFail($id);
        $type->update(['is_active' => ! $type->is_active]);
    }

    public function createDeductionType(array $data): void
    {
        SalaryDeductionType::query()->create([
            'code' => strtolower(trim($data['code'])),
            'name' => trim($data['name']),
            'is_active' => true,
        ]);
    }

    public function toggleDeductionType(int $id): void
    {
        $type = SalaryDeductionType::query()->findOrFail($id);
        $type->update(['is_active' => ! $type->is_active]);
    }

    public function recordSalaryChange(int $employeeId, float $amount, ?int $recordedBy, ?string $note): string
    {
        $this->assertPositiveAmount($amount);
        $employee = Employee::query()->findOrFail($employeeId);
        $hasHistory = $employee->salaryHistories()->exists();

        $effectiveFrom = $hasHistory ? $this->nextMonthStart() : $this->currentMonthStart();

        SalaryHistory::query()->create([
            'employee_id' => $employeeId,
            'amount' => $amount,
            'effective_from' => $effectiveFrom,
            'recorded_by' => $recordedBy,
            'note' => $this->nullableNote($note),
        ]);

        return $effectiveFrom;
    }

    public function recordAllowanceChange(int $employeeId, int $typeId, string $action, ?float $amount, ?int $recordedBy, ?string $note): string
    {
        if (! in_array($action, ['set', 'remove'], true)) {
            throw new SalaryActionException('Aksi tunjangan tidak valid.');
        }

        $employee = Employee::query()->findOrFail($employeeId);
        $type = SalaryAllowanceType::query()->findOrFail($typeId);
        $hasHistory = $employee->salaryAllowanceChanges()
            ->where('allowance_type_id', $typeId)
            ->exists();
        $effectiveFrom = $hasHistory ? $this->nextMonthStart() : $this->currentMonthStart();

        if ($action === 'set') {
            if (! $type->is_active) {
                throw new SalaryActionException('Jenis tunjangan sudah tidak aktif.');
            }

            if ($amount === null) {
                throw new SalaryActionException('Nominal tunjangan wajib diisi.');
            }

            $this->assertPositiveAmount($amount);
        } else {
            $activeChange = $this->allowanceChangesFor($employeeId, $effectiveFrom)
                ->first(fn (SalaryAllowanceChange $change) => $change->allowance_type_id === $typeId);

            if (! $activeChange) {
                throw new SalaryActionException('Tunjangan tersebut tidak sedang aktif untuk pegawai ini.');
            }

            $amount = null;
        }

        SalaryAllowanceChange::query()->create([
            'employee_id' => $employeeId,
            'allowance_type_id' => $typeId,
            'action' => $action,
            'amount' => $amount,
            'effective_from' => $effectiveFrom,
            'recorded_by' => $recordedBy,
            'note' => $this->nullableNote($note),
        ]);

        return $effectiveFrom;
    }

    public function createOrRefreshDraft(int $employeeId, string $period, ?int $preparedBy): SalarySlip
    {
        $this->assertPeriod($period);
        $periodStart = Carbon::createFromFormat('!Y-m', $period)->startOfMonth();

        return DB::transaction(function () use ($employeeId, $period, $periodStart, $preparedBy) {
            Employee::query()->lockForUpdate()->findOrFail($employeeId);
            $salaryHistory = SalaryHistory::query()
                ->where('employee_id', $employeeId)
                ->whereDate('effective_from', '<=', $periodStart->toDateString())
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();

            if (! $salaryHistory) {
                throw new SalaryActionException('Gaji pokok belum dikonfigurasi untuk periode tersebut.');
            }

            $slip = SalarySlip::query()
                ->where('employee_id', $employeeId)
                ->where('period_month', $period)
                ->lockForUpdate()
                ->first();

            if ($slip?->status === 'published') {
                throw new SalaryActionException('Slip gaji periode ini sudah diterbitkan dan tidak dapat dibuat ulang.');
            }

            if (! $slip) {
                $slip = SalarySlip::query()->create([
                    'employee_id' => $employeeId,
                    'period_month' => $period,
                    'status' => 'draft',
                    'base_salary' => $salaryHistory->amount,
                    'prepared_by' => $preparedBy,
                ]);
            } else {
                $slip->update([
                    'base_salary' => $salaryHistory->amount,
                    'prepared_by' => $preparedBy,
                ]);
                $slip->items()->whereIn('item_type', ['allowance', 'overtime'])->delete();
            }

            $allowanceChanges = $this->allowanceChangesFor($employeeId, $periodStart->toDateString());

            foreach ($allowanceChanges as $change) {
                if ($change->action !== 'set' || ! $change->allowanceType) {
                    continue;
                }

                $slip->items()->create([
                    'item_type' => 'allowance',
                    'name' => $change->allowanceType->name,
                    'amount' => $change->amount,
                    'note' => $change->note,
                    'source_type' => 'salary_allowance_change',
                    'source_id' => $change->id,
                    'component_id' => $change->allowance_type_id,
                ]);
            }

            $approvedOvertime = OvertimeRequest::query()
                ->where('employee_id', $employeeId)
                ->where('period_month', $period)
                ->where('status', 'approved')
                ->orderBy('overtime_date')
                ->orderBy('id')
                ->get();

            foreach ($approvedOvertime as $overtime) {
                $slip->items()->create([
                    'item_type' => 'overtime',
                    'name' => 'Lembur '.$overtime->overtime_date->format('d-m-Y'),
                    'amount' => $overtime->approved_amount,
                    'note' => $overtime->reason,
                    'source_type' => 'overtime_request',
                    'source_id' => $overtime->id,
                    'source_date' => $overtime->overtime_date,
                ]);
            }

            $this->refreshDraftTotals($slip);

            return $this->findSlip($slip->id)
                ?? throw new ModelNotFoundException('Slip gaji tidak ditemukan.');
        });
    }

    public function addDeduction(int $slipId, int $typeId, float $amount, string $note): SalarySlip
    {
        $this->assertPositiveAmount($amount);
        $note = trim($note);

        if ($note === '') {
            throw new SalaryActionException('Catatan pemotongan wajib diisi.');
        }

        return DB::transaction(function () use ($slipId, $typeId, $amount, $note) {
            $slip = $this->findDraftForUpdate($slipId);
            $type = SalaryDeductionType::query()
                ->where('is_active', true)
                ->find($typeId);

            if (! $type) {
                throw new SalaryActionException('Jenis pemotongan tidak ditemukan atau sudah tidak aktif.');
            }

            $slip->items()->create([
                'item_type' => 'deduction',
                'name' => $type->name,
                'amount' => $amount,
                'note' => $note,
                'source_type' => 'salary_deduction_type',
                'source_id' => $type->id,
                'component_id' => $type->id,
            ]);

            $this->refreshDraftTotals($slip);

            return $this->findSlip($slipId)
                ?? throw new ModelNotFoundException('Slip gaji tidak ditemukan.');
        });
    }

    public function removeDeduction(int $slipId, int $itemId): SalarySlip
    {
        return DB::transaction(function () use ($slipId, $itemId) {
            $slip = $this->findDraftForUpdate($slipId);
            $item = $slip->items()
                ->where('item_type', 'deduction')
                ->find($itemId);

            if (! $item) {
                throw new SalaryActionException('Item pemotongan tidak ditemukan.');
            }

            $item->delete();
            $this->refreshDraftTotals($slip);

            return $this->findSlip($slipId)
                ?? throw new ModelNotFoundException('Slip gaji tidak ditemukan.');
        });
    }

    public function publish(int $slipId, ?int $publishedBy): SalarySlip
    {
        return DB::transaction(function () use ($slipId, $publishedBy) {
            $slip = SalarySlip::query()->lockForUpdate()->find($slipId);

            if (! $slip) {
                throw new SalaryActionException('Slip gaji tidak ditemukan.');
            }

            if ($slip->status !== 'draft') {
                throw new SalaryActionException('Hanya slip draft yang dapat diterbitkan.');
            }

            $this->refreshDraftTotals($slip);
            $slip->update([
                'status' => 'published',
                'published_by' => $publishedBy,
                'published_at' => now(),
            ]);

            $published = $this->findSlip($slipId)
                ?? throw new ModelNotFoundException('Slip gaji tidak ditemukan.');
            $this->notifyPayslipPublished($published);
            return $published;
        });
    }

    public function addAdjustment(int $slipId, float $amount, string $note, ?int $recordedBy): SalarySlip
    {
        if (! is_finite($amount) || $amount == 0 || abs($amount) > 999999999999.99) {
            throw new SalaryActionException('Nominal koreksi harus lebih atau kurang dari 0 dan tidak melebihi batas.');
        }

        $note = trim($note);

        if ($note === '') {
            throw new SalaryActionException('Catatan koreksi wajib diisi.');
        }

        DB::transaction(function () use ($slipId, $amount, $note, $recordedBy) {
            $slip = SalarySlip::query()->lockForUpdate()->find($slipId);

            if (! $slip || $slip->status !== 'published') {
                throw new SalaryActionException('Koreksi hanya dapat ditambahkan pada slip yang sudah diterbitkan.');
            }

            SalarySlipAdjustment::query()->create([
                'salary_slip_id' => $slipId,
                'amount' => $amount,
                'note' => $note,
                'recorded_by' => $recordedBy,
            ]);
        });

        return $this->findSlip($slipId)
            ?? throw new ModelNotFoundException('Slip gaji tidak ditemukan.');
    }

    public function findSlip(int $slipId): ?SalarySlip
    {
        return SalarySlip::query()
            ->with([
                'employee',
                'items' => fn ($query) => $query->orderBy('id'),
                'adjustments.recorder',
                'publisher',
            ])
            ->find($slipId);
    }

    public function publishedForEmployee(int $employeeId, string $period): ?SalarySlip
    {
        return $this->publishedSlipDetailsQuery()
            ->where('employee_id', $employeeId)
            ->where('period_month', $period)
            ->first();
    }

    public function publishedSlipByIdForEmployee(int $employeeId, int $slipId): ?SalarySlip
    {
        return $this->publishedSlipDetailsQuery()
            ->where('employee_id', $employeeId)
            ->whereKey($slipId)
            ->first();
    }

    public function publishedSlipsForEmployee(int $employeeId): Collection
    {
        return $this->publishedSlipDetailsQuery()
            ->where('employee_id', $employeeId)
            ->orderByDesc('period_month')
            ->orderByDesc('id')
            ->get();
    }

    protected function publishedSlipDetailsQuery(): Builder
    {
        return SalarySlip::query()
            ->where('status', 'published')
            ->with([
                'items' => fn ($query) => $query->orderBy('id'),
                'adjustments',
            ]);
    }

    protected function allowanceChangesFor(int $employeeId, string $effectiveDate): Collection
    {
        $changes = SalaryAllowanceChange::query()
            ->where('employee_id', $employeeId)
            ->whereDate('effective_from', '<=', $effectiveDate)
            ->with('allowanceType')
            ->orderBy('effective_from')
            ->orderBy('id')
            ->get();

        return $changes
            ->groupBy('allowance_type_id')
            ->map(fn (Collection $typeChanges) => $typeChanges->last())
            ->filter(fn (SalaryAllowanceChange $change) => $change->action === 'set')
            ->values();
    }

    protected function refreshDraftTotals(SalarySlip $slip): void
    {
        $items = $slip->items()->get();

        $slip->update([
            'total_allowances' => $this->fromCents($items->where('item_type', 'allowance')->sum(fn ($item) => $this->toCents($item->amount))),
            'total_overtime' => $this->fromCents($items->where('item_type', 'overtime')->sum(fn ($item) => $this->toCents($item->amount))),
            'total_deductions' => $this->fromCents($items->where('item_type', 'deduction')->sum(fn ($item) => $this->toCents($item->amount))),
        ]);
    }

    protected function toCents(string|float|int|null $value): int
    {
        $amount = number_format((float) $value, 2, '.', '');
        [$whole, $fraction] = explode('.', $amount);

        return ((int) $whole * 100) + (int) $fraction;
    }

    protected function fromCents(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }

    protected function findDraftForUpdate(int $slipId): SalarySlip
    {
        $slip = SalarySlip::query()->lockForUpdate()->find($slipId);

        if (! $slip) {
            throw new SalaryActionException('Slip gaji tidak ditemukan.');
        }

        if ($slip->status !== 'draft') {
            throw new SalaryActionException('Rincian slip yang sudah diterbitkan tidak dapat diubah.');
        }

        return $slip;
    }

    protected function nextMonthStart(): string
    {
        return now()->startOfMonth()->addMonth()->toDateString();
    }

    protected function currentMonthStart(): string
    {
        return now()->startOfMonth()->toDateString();
    }

    protected function nullableNote(?string $note): ?string
    {
        $note = trim((string) $note);

        return $note === '' ? null : $note;
    }

    protected function assertPositiveAmount(float $amount): void
    {
        if (! is_finite($amount) || $amount <= 0 || $amount > 999999999999.99) {
            throw new SalaryActionException('Nominal wajib lebih dari 0 dan tidak melebihi batas.');
        }
    }

    protected function assertPeriod(string $period): void
    {
        if (! preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $period, $matches) || (int) $matches[1] < 1) {
            throw new SalaryActionException('Periode gaji harus menggunakan format YYYY-MM.');
        }
    }

    protected function notifyPayslipPublished(SalarySlip $slip): void
    {
        $userId = $slip->employee?->user_id;
        if (! $userId) {
            return;
        }

        $period = $slip->period_month;
        $this->notifications->notifyAfterCommit(
            userId: $userId,
            type: 'payslip_published',
            title: 'Slip Gaji Terbit',
            message: 'Slip gaji periode ' . $period . ' sudah diterbitkan dan dapat dilihat.',
            referenceType: 'salary_slip',
            referenceId: $slip->id,
            data: [
                'salary_slip_id' => $slip->id,
                'period' => $period,
            ],
            dedupeKey: 'payslip_published:' . $slip->id
        );
    }
}
