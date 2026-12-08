<?php

namespace Modules\Salary\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Modules\Master\Models\Employee;
use Modules\Salary\Models\SalaryAllowanceType;
use Modules\Salary\Models\SalaryDeductionType;
use Modules\Salary\Models\SalarySlipItem;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class SalaryExport extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithCustomValueBinder, WithHeadings
{
    public function __construct(
        protected Collection $employees,
        protected Collection $slips,
        protected Collection $allowanceTypes,
        protected Collection $deductionTypes
    ) {}

    public function headings(): array
    {
        return array_merge(
            ['Nama Pegawai', 'Jabatan', 'Divisi', 'Gaji Pokok'],
            $this->allowanceTypeHeadings(),
            ['Lembur'],
            $this->deductionTypeHeadings(),
            ['Total', 'Status Slip']
        );
    }

    public function array(): array
    {
        return $this->employees
            ->map(function (Employee $employee) {
                $slip = $this->slips->get($employee->id);
                $items = $slip?->items ?? collect();
                $placement = $employee->placements
                    ->whereNull('end_date')
                    ->sortByDesc('start_date')
                    ->first();
                $row = [
                    $employee->name,
                    $placement?->position?->name ?? '-',
                    $placement?->department?->name ?? '-',
                    $slip ? (float) $slip->base_salary : null,
                ];

                foreach ($this->allowanceTypes as $type) {
                    $row[] = $slip
                        ? $this->sumComponent($items, 'allowance', $type->id)
                        : null;
                }

                $row[] = $slip
                    ? $this->sumItemType($items, 'overtime')
                    : null;

                foreach ($this->deductionTypes as $type) {
                    $row[] = $slip
                        ? $this->sumComponent($items, 'deduction', $type->id)
                        : null;
                }

                $row[] = $slip?->total;
                $row[] = match ($slip?->status) {
                    'draft' => 'Draft',
                    'published' => 'Diterbitkan',
                    default => 'Belum disiapkan',
                };

                return $row;
            })
            ->all();
    }

    public function bindValue(Cell $cell, $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    protected function allowanceTypeHeadings(): array
    {
        return $this->allowanceTypes
            ->map(fn (SalaryAllowanceType $type) => 'Tunjangan - '.$type->name.' ('.$type->code.')')
            ->all();
    }

    protected function deductionTypeHeadings(): array
    {
        return $this->deductionTypes
            ->map(fn (SalaryDeductionType $type) => 'Potongan - '.$type->name.' ('.$type->code.')')
            ->all();
    }

    protected function sumComponent(Collection $items, string $itemType, int $componentId): float
    {
        return $items
            ->where('item_type', $itemType)
            ->where('component_id', $componentId)
            ->sum(fn (SalarySlipItem $item) => (float) $item->amount);
    }

    protected function sumItemType(Collection $items, string $itemType): float
    {
        return $items
            ->where('item_type', $itemType)
            ->sum(fn (SalarySlipItem $item) => (float) $item->amount);
    }
}
