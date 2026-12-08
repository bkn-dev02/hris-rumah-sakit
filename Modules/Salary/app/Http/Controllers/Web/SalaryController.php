<?php

namespace Modules\Salary\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Salary\Contracts\Services\SalaryServiceInterface;
use Modules\Salary\Exceptions\SalaryActionException;
use Modules\Salary\Exports\SalaryExport;

class SalaryController extends Controller
{
    public function __construct(
        protected SalaryServiceInterface $salaryService
    ) {}

    public function index(Request $request)
    {
        $filters = $this->validatedReportFilters($request);
        $listing = $this->salaryService->employeesForPeriod($filters['period'], $filters['department_id']);

        return view('salary::admin.index', [
            'period' => $filters['period'],
            'departmentId' => $filters['department_id'],
            'departments' => $this->salaryService->activeDepartments(),
            'employees' => $listing['employees'],
            'slips' => $listing['slips'],
        ]);
    }

    public function export(Request $request)
    {
        $filters = $this->validatedReportFilters($request);
        $listing = $this->salaryService->employeesForPeriod($filters['period'], $filters['department_id']);
        $export = new SalaryExport(
            $listing['employees'],
            $listing['slips'],
            $this->salaryService->allowanceTypes(),
            $this->salaryService->deductionTypes()
        );
        $departmentSuffix = $filters['department_id'] ? '-divisi-'.$filters['department_id'] : '';

        return Excel::download(
            $export,
            'laporan-gaji-'.$filters['period'].$departmentSuffix.'.xlsx'
        );
    }

    public function types()
    {
        return view('salary::admin.types', [
            'allowanceTypes' => $this->salaryService->allowanceTypes(),
            'deductionTypes' => $this->salaryService->deductionTypes(),
        ]);
    }

    public function storeAllowanceType(Request $request)
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:60', 'alpha_dash', 'unique:salary_allowance_types,code'],
            'name' => ['required', 'string', 'max:120'],
        ], [
            'code.unique' => 'Kode jenis tunjangan sudah digunakan.',
        ]);
        $this->salaryService->createAllowanceType($validated);

        return back()->with('success', 'Jenis tunjangan berhasil ditambahkan.');
    }

    public function toggleAllowanceType(int $type)
    {
        $this->salaryService->toggleAllowanceType($type);

        return back()->with('success', 'Status jenis tunjangan berhasil diperbarui.');
    }

    public function storeDeductionType(Request $request)
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:60', 'alpha_dash', 'unique:salary_deduction_types,code'],
            'name' => ['required', 'string', 'max:120'],
        ], [
            'code.unique' => 'Kode jenis pemotongan sudah digunakan.',
        ]);
        $this->salaryService->createDeductionType($validated);

        return back()->with('success', 'Jenis pemotongan berhasil ditambahkan.');
    }

    public function toggleDeductionType(int $type)
    {
        $this->salaryService->toggleDeductionType($type);

        return back()->with('success', 'Status jenis pemotongan berhasil diperbarui.');
    }

    public function employee(int $employee)
    {
        $employee = $this->salaryService->employeeSetup($employee);
        $effectiveThrough = now()->startOfMonth()->addMonth()->toDateString();
        $allowanceState = $employee->salaryAllowanceChanges
            ->filter(fn ($change) => $change->effective_from->toDateString() <= $effectiveThrough)
            ->sortBy(fn ($change) => $change->effective_from->format('Y-m-d').'-'.str_pad((string) $change->id, 12, '0', STR_PAD_LEFT))
            ->groupBy('allowance_type_id')
            ->map(fn ($changes) => $changes->last())
            ->filter(fn ($change) => $change->action === 'set')
            ->values();

        return view('salary::admin.employee', [
            'employee' => $employee,
            'allowanceTypes' => $this->salaryService->allowanceTypes(true),
            'allowanceState' => $allowanceState,
        ]);
    }

    public function storeBaseSalary(Request $request, int $employee)
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $effectiveFrom = $this->salaryService->recordSalaryChange(
                $employee,
                (float) $validated['amount'],
                $request->user()->employee?->id,
                $validated['note'] ?? null
            );
        } catch (SalaryActionException $exception) {
            return back()->withInput()->withErrors(['salary' => $exception->getMessage()]);
        }

        return back()->with('success', 'Riwayat gaji berhasil ditambahkan dan berlaku mulai '.$effectiveFrom.'.');
    }

    public function storeAllowance(Request $request, int $employee)
    {
        $validated = $request->validate([
            'allowance_type_id' => ['required', 'integer', 'exists:salary_allowance_types,id'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $effectiveFrom = $this->salaryService->recordAllowanceChange(
                $employee,
                (int) $validated['allowance_type_id'],
                'set',
                (float) $validated['amount'],
                $request->user()->employee?->id,
                $validated['note'] ?? null
            );
        } catch (SalaryActionException $exception) {
            return back()->withInput()->withErrors(['allowance' => $exception->getMessage()]);
        }

        return back()->with('success', 'Riwayat tunjangan berhasil ditambahkan dan berlaku mulai '.$effectiveFrom.'.');
    }

    public function removeAllowance(Request $request, int $employee, int $type)
    {
        try {
            $this->salaryService->recordAllowanceChange(
                $employee,
                $type,
                'remove',
                null,
                $request->user()->employee?->id,
                'Penghentian tunjangan'
            );
        } catch (SalaryActionException $exception) {
            return back()->withErrors(['allowance' => $exception->getMessage()]);
        }

        return back()->with('success', 'Tunjangan dijadwalkan berhenti mulai bulan depan.');
    }

    public function createDraft(Request $request, int $employee, string $period)
    {
        $validated = $request->validate([
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
        ]);

        try {
            $slip = $this->salaryService->createOrRefreshDraft(
                $employee,
                $period,
                $request->user()->employee?->id
            );
        } catch (SalaryActionException $exception) {
            return back()->withErrors(['salary' => $exception->getMessage()]);
        }

        return redirect()
            ->route('salary.slips.show', array_merge(
                ['slip' => $slip->id],
                array_filter(['department_id' => $validated['department_id'] ?? null])
            ))
            ->with('success', 'Draft slip berhasil dibuat atau diperbarui dari sumber gaji dan lembur.');
    }

    public function showSlip(int $slip)
    {
        $slip = $this->salaryService->findSlip($slip);

        abort_if(! $slip, 404, 'Slip gaji tidak ditemukan.');

        return view('salary::admin.show', [
            'slip' => $slip,
            'deductionTypes' => $slip->status === 'draft'
                ? $this->salaryService->deductionTypes(true)
                : collect(),
        ]);
    }

    public function storeDeduction(Request $request, int $slip)
    {
        $validated = $request->validate([
            'deduction_type_id' => ['required', 'integer', 'exists:salary_deduction_types,id'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99'],
            'note' => ['required', 'string', 'max:2000'],
        ], [
            'note.required' => 'Catatan pemotongan wajib diisi.',
        ]);

        try {
            $this->salaryService->addDeduction(
                $slip,
                (int) $validated['deduction_type_id'],
                (float) $validated['amount'],
                $validated['note']
            );
        } catch (SalaryActionException $exception) {
            return back()->withInput()->withErrors(['deduction' => $exception->getMessage()]);
        }

        return back()->with('success', 'Item pemotongan berhasil ditambahkan.');
    }

    public function removeDeduction(int $slip, int $item)
    {
        try {
            $this->salaryService->removeDeduction($slip, $item);
        } catch (SalaryActionException $exception) {
            return back()->withErrors(['deduction' => $exception->getMessage()]);
        }

        return back()->with('success', 'Item pemotongan draft berhasil dihapus.');
    }

    public function publish(Request $request, int $slip)
    {
        try {
            $this->salaryService->publish($slip, $request->user()->employee?->id);
        } catch (SalaryActionException $exception) {
            return back()->withErrors(['publish' => $exception->getMessage()]);
        }

        return back()->with('success', 'Slip gaji berhasil diterbitkan dan dapat dilihat pegawai.');
    }

    public function storeAdjustment(Request $request, int $slip)
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'not_in:0', 'between:-999999999999.99,999999999999.99'],
            'note' => ['required', 'string', 'max:2000'],
        ], [
            'note.required' => 'Catatan koreksi wajib diisi.',
        ]);

        try {
            $this->salaryService->addAdjustment(
                $slip,
                (float) $validated['amount'],
                $validated['note'],
                $request->user()->employee?->id
            );
        } catch (SalaryActionException $exception) {
            return back()->withInput()->withErrors(['adjustment' => $exception->getMessage()]);
        }

        return back()->with('success', 'Koreksi berhasil dicatat sebagai item baru.');
    }

    protected function validatedReportFilters(Request $request): array
    {
        $validated = $request->validate([
            'period' => ['nullable', 'date_format:Y-m'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
        ], [
            'period.date_format' => 'Periode harus menggunakan format YYYY-MM.',
        ]);

        return [
            'period' => $validated['period'] ?? now()->format('Y-m'),
            'department_id' => isset($validated['department_id']) ? (int) $validated['department_id'] : null,
        ];
    }
}
