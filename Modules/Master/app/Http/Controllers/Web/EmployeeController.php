<?php

namespace Modules\Master\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Attendance\Models\AttendanceLocation;
use Modules\Master\Http\Requests\StoreEmployeeRequest;
use Modules\Master\Http\Requests\UpdateEmployeeRequest;
use Modules\Master\Contracts\Services\EmployeeServiceInterface;
use Modules\Master\Contracts\Services\EmploymentStatusServiceInterface;
use Modules\Master\DTOs\EmployeeData;
use Modules\Master\DTOs\InitialEmployeePlacementData;
use Modules\Security\Services\UserService;
use Modules\Master\Models\Employee;
use Modules\Master\Models\Department;
use Modules\Master\Models\Position;
use Modules\Leave\Contracts\Repositories\LeaveTypeRepositoryInterface;
use Modules\Leave\Contracts\Repositories\EmployeeLeaveQuotaRepositoryInterface;
use Modules\Leave\Contracts\Repositories\LeaveRequestRepositoryInterface;

class EmployeeController extends Controller
{
    public function __construct(
        protected EmployeeServiceInterface $employeeService,
        protected EmploymentStatusServiceInterface $employmentStatusService,
        protected UserService $userService,
        protected LeaveTypeRepositoryInterface $leaveTypeRepository,
        protected EmployeeLeaveQuotaRepositoryInterface $employeeLeaveQuotaRepository,
        protected LeaveRequestRepositoryInterface $leaveRequestRepository
    ) {}

    public function index(Request $request)
    {
        $selectedDepartmentId = $this->validatedDepartmentFilter($request);
        $scope = $this->resolveDepartmentScope($request);
        $departmentIds = $this->resolveListDepartmentIds($scope, $selectedDepartmentId);

        $employees = $this->employeeService->paginate(
            10,
            trashed: $request->boolean('trashed'),
            departmentIds: $departmentIds
        )->appends($request->only(['trashed', 'department_id']));
        $attendanceLocations = AttendanceLocation::query()
            ->active()
            ->orderBy('name')
            ->get();
        $departments = $this->filterDepartments($scope);

        return view('master::employees.index', compact(
            'employees',
            'attendanceLocations',
            'departments',
            'selectedDepartmentId'
        ));
    }

    public function exportPdf(Request $request)
    {
        $selectedDepartmentId = $this->validatedDepartmentFilter($request);
        $scope = $this->resolveDepartmentScope($request);
        $departmentIds = $this->resolveListDepartmentIds($scope, $selectedDepartmentId);
        $trashed = $request->boolean('trashed');

        $employees = $this->employeeService->exportList(
            trashed: $trashed,
            departmentIds: $departmentIds
        );

        $departmentName = 'Semua Departemen';
        if ($selectedDepartmentId !== null && $departmentIds === [$selectedDepartmentId]) {
            $departmentName = Department::query()->find($selectedDepartmentId)?->name ?? $departmentName;
        }

        $pdf = Pdf::loadView('master::employees.export-pdf', [
            'employees' => $employees,
            'trashed' => $trashed,
            'departmentName' => $departmentName,
            'printedBy' => $request->user()->employee?->name ?? $request->user()->username,
            'printedAt' => now(),
        ])->setPaper('a4', 'landscape');

        return $pdf->download($this->buildExportFilename($departmentName, $trashed));
    }

    protected function validatedDepartmentFilter(Request $request): ?int
    {
        $validated = $request->validate([
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
        ], [
            'department_id.exists' => 'Departemen tidak ditemukan.',
        ]);

        return isset($validated['department_id']) ? (int) $validated['department_id'] : null;
    }

    protected function resolveListDepartmentIds(?array $scope, ?int $selectedDepartmentId): ?array
    {
        if ($selectedDepartmentId === null) {
            return $scope;
        }

        if ($scope === null) {
            return [$selectedDepartmentId];
        }

        return in_array($selectedDepartmentId, $scope, true) ? [$selectedDepartmentId] : [0];
    }

    protected function filterDepartments(?array $scope)
    {
        return Department::query()
            ->when($scope !== null, fn($query) => $query->whereIn('id', $scope))
            ->orderBy('name', 'asc')
            ->get(['id', 'name']);
    }

    protected function buildExportFilename(string $departmentName, bool $trashed): string
    {
        $filename = 'daftar-pegawai_' . now()->toDateString();

        if ($departmentName !== 'Semua Departemen') {
            $filename .= '_' . Str::slug($departmentName);
        }

        if ($trashed) {
            $filename .= '_nonaktif';
        }

        return $filename . '.pdf';
    }

    protected function resolveDepartmentScope(Request $request): ?array
    {
        $isGlobalRole = $request->user()
            ->roles()
            ->whereIn('code', ['super-admin', 'admin', 'hrd', 'direktur'])
            ->exists();

        if ($isGlobalRole) {
            return null;
        }

        $department = $request->user()->employee?->currentDepartment();

        if (!$department) {
            return [0];
        }

        $departmentIds = [$department->id];
        $children = Department::whereIn('parent_id', $departmentIds)->pluck('id')->all();

        while ($children) {
            $children = array_values(array_diff($children, $departmentIds));
            if (!$children) {
                break;
            }

            $departmentIds = array_merge($departmentIds, $children);
            $children = Department::whereIn('parent_id', $children)->pluck('id')->all();
        }

        return array_values(array_unique($departmentIds));
    }

    public function create()
    {
        $employee = new Employee();
        $employmentStatuses = $this->employmentStatusService->getAll();
        $users = $this->userService->availableForEmployee();
        $departments = Department::query()->orderBy('name')->get();
        $positions = Position::query()->orderBy('name')->get();
        $attendanceLocations = AttendanceLocation::query()
            ->active()
            ->orderBy('name')
            ->get();

        return view('master::employees.create', compact(
            'employmentStatuses',
            'users',
            'employee',
            'departments',
            'positions',
            'attendanceLocations'
        ));
    }

    public function store(StoreEmployeeRequest $request)
    {
        $validated = $request->validated();

        $photo = $request->hasFile('photo')
            ? $request->file('photo')->store('employees/photos', 'public')
            : null;

        $initialPlacement = filled($validated['department_id'] ?? null)
            ? InitialEmployeePlacementData::fromArray([
                ...$validated,
                'created_by' => $request->user()->id,
            ])
            : null;

        $this->employeeService->create(
            EmployeeData::fromArray($validated),
            $photo,
            $initialPlacement,
            $validated['attendance_location_id'] ?? null
        );

        return redirect()
            ->route('master.employees.index')
            ->with('success', 'Employee berhasil ditambahkan.');
    }

    public function show(string $employee)
    {
        $employee = $this->employeeService->findBySlug($employee);
        $quotaYear = now()->year;
        $leaveQuotas = $this->employeeLeaveQuotaRepository
            ->forEmployeeYear($employee->id, $quotaYear)
            ->map(function ($quota) use ($employee, $quotaYear) {
                $usedDays = $this->leaveRequestRepository->usedDaysByEmployeeAndType(
                    $employee->id,
                    $quota->leave_type_id,
                    $quotaYear,
                );

                return [
                    'leave_type' => $quota->leaveType,
                    'quota_days' => $quota->quota_days,
                    'used_days' => $usedDays,
                    'remaining_days' => max(0, $quota->quota_days - $usedDays),
                ];
            });
        $attendances = $employee->attendances()
            ->with(['shift', 'status', 'checkIn', 'checkOut'])
            ->latest('work_date')
            ->get();

        return view('master::employees.show', compact('employee', 'attendances', 'leaveQuotas', 'quotaYear'));
    }

    public function edit(Request $request, string $employee)
    {
        $employee = $this->employeeService->findBySlug($employee);
        $employmentStatuses = $this->employmentStatusService->getAll();
        $users = $this->userService->availableForEmployee($employee->user_id);

        $quotaYear = (int) $request->get('quota_year', now()->year);
        $leaveTypes = $this->leaveTypeRepository->allActiveRequiringQuota();
        $existingQuotas = $this->employeeLeaveQuotaRepository->forEmployeeYear($employee->id, $quotaYear);

        $usedDays = $leaveTypes->mapWithKeys(function ($leaveType) use ($employee, $quotaYear) {
            return [$leaveType->id => $this->leaveRequestRepository->usedDaysByEmployeeAndType($employee->id, $leaveType->id, $quotaYear)];
        });

        return view('master::employees.edit', compact(
            'employee',
            'employmentStatuses',
            'users',
            'leaveTypes',
            'existingQuotas',
            'quotaYear',
            'usedDays'
        ));
    }

    public function update(UpdateEmployeeRequest $request, string $employee)
    {
        $validated = $request->validated();

        $photo = null;

        if ($request->hasFile('photo')) {
            $current = $this->employeeService->findBySlug($employee);

            if ($current->photo) {
                Storage::disk('public')->delete($current->photo);
            }

            $photo = $request->file('photo')->store('employees/photos', 'public');
        }

        $this->employeeService->update($employee, EmployeeData::fromArray($validated), $photo);

        return redirect()
            ->route('master.employees.index')
            ->with('success', 'Employee berhasil diperbarui.');
    }

    public function destroy(string $employee)
    {
        $this->employeeService->delete($employee);

        return redirect()
            ->route('master.employees.index')
            ->with('success', 'Employee berhasil dihapus.');
    }

    public function setAttendanceLocation(Request $request, string $employee)
    {
        $validated = $request->validate([
            'attendance_location_id' => ['nullable', 'integer', 'exists:attendance_locations,id'],
        ]);

        $employeeModel = $this->employeeService->findBySlug($employee);
        $employeeModel->update([
            'attendance_location_id' => $validated['attendance_location_id'] ?? null,
        ]);

        return redirect()
            ->route('master.employees.index')
            ->with('success', 'Lokasi absensi pegawai berhasil diperbarui.');
    }

    public function restore(string $employee)
    {
        $this->employeeService->restore($employee);

        return redirect()
            ->route('master.employees.index')
            ->with('success', 'Employee berhasil dipulihkan.');
    }

    public function forceDelete(string $employee)
    {
        $this->employeeService->forceDelete($employee);

        return redirect()
            ->route('master.employees.index')
            ->with('success', 'Employee berhasil dihapus permanen.');
    }
}
