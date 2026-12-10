<?php

namespace Modules\Schedule\Http\Controllers\Web;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Modules\Master\Models\Employee;
use Modules\Schedule\Contracts\Services\SpLetterServiceInterface;

class SpLetterController extends Controller
{
    public function __construct(
        protected SpLetterServiceInterface $spLetterService
    ) {}

    public function createManual()
    {
        $employees = Employee::query()
            ->where('is_active', true)
            ->with(['placements' => fn($query) => $query
                ->active()
                ->with('department')
                ->orderByDesc('start_date')])
            ->orderByName()
            ->get()
            ->map(fn($employee) => [
                'id' => $employee->id,
                'name' => $employee->name,
                'department_name' => $employee->placements->first()?->department?->name,
            ])
            ->filter(fn(array $employee) => $employee['department_name'] !== null)
            ->values();

        return view('schedule::sp-candidates.manual-issue', compact('employees'));
    }

    public function store(Request $request, int $spCandidate)
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $this->spLetterService->issue(
            spCandidateId: $spCandidate,
            file: $validated['file'],
            issuedByEmployeeId: $request->user()->employee->id,
        );

        return redirect()
            ->route('schedule.sp-candidates.index')
            ->with('success', 'Surat SP berhasil diterbitkan.');
    }

    public function storeManual(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'violation_description' => ['required', 'string', 'max:3000'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $employee = Employee::query()
            ->where('is_active', true)
            ->find($validated['employee_id']);
        if (! $employee) {
            throw ValidationException::withMessages([
                'employee_id' => 'Pegawai yang dipilih tidak aktif atau tidak ditemukan.',
            ]);
        }

        $department = $employee->currentDepartment();
        if (! $department) {
            throw ValidationException::withMessages([
                'employee_id' => 'Pegawai belum memiliki penempatan divisi aktif.',
            ]);
        }

        $issuerEmployeeId = $request->user()->employee?->id;
        if (! $issuerEmployeeId) {
            abort(403, 'Akun penerbit SP tidak terhubung ke data pegawai.');
        }

        $this->spLetterService->issueManually(
            employeeId: $employee->id,
            departmentId: $department->id,
            date: Carbon::createFromFormat('Y-m-d', $validated['date']),
            violationDescription: $validated['violation_description'],
            file: $validated['file'],
            issuedByEmployeeId: $issuerEmployeeId,
        );

        return redirect()
            ->route('schedule.sp-candidates.index', ['tab' => 'issued'])
            ->with('success', 'Surat SP manual berhasil diterbitkan.');
    }
}
