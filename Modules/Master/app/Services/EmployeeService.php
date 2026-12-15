<?php

namespace Modules\Master\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Master\Contracts\Repositories\EmployeeRepositoryInterface;
use Modules\Master\Contracts\Services\EmployeePlacementServiceInterface;
use Modules\Master\Contracts\Services\EmployeeServiceInterface;
use Modules\Master\DTOs\EmployeeData;
use Modules\Master\DTOs\EmployeePlacementData;
use Modules\Master\DTOs\InitialEmployeePlacementData;
use Modules\Master\Models\Employee;
use Modules\Security\Models\User;
use Modules\Security\Models\Role;
use Modules\Security\Services\SingleDeviceSessionService;

class EmployeeService implements EmployeeServiceInterface
{
    public function __construct(
        protected EmployeeRepositoryInterface $employeeRepository,
        protected EmployeePlacementServiceInterface $placementService,
        protected SingleDeviceSessionService $sessions
    ) {}

    public function getAll(): Collection
    {
        return $this->employeeRepository->all();
    }

    public function getEmployeeStatusCounts(): array
    {
        return $this->employeeRepository->getActiveInactiveCounts();
    }

    public function paginate(int $perPage = 10, bool $trashed = false, ?array $departmentIds = null): LengthAwarePaginator
    {
        return $this->employeeRepository->paginate($perPage, $trashed, $departmentIds);
    }

    public function exportList(bool $trashed = false, ?array $departmentIds = null): Collection
    {
        return $this->employeeRepository->exportList($trashed, $departmentIds);
    }

    public function findBySlug(string $slug, bool $withTrashed = false): Employee
    {
        $employee = $this->employeeRepository->findBySlug($slug, $withTrashed);

        if (!$employee) {
            throw new ModelNotFoundException('Employee tidak ditemukan.');
        }

        return $employee;
    }

    public function create(
        EmployeeData $data,
        ?string $photo = null,
        ?InitialEmployeePlacementData $initialPlacement = null,
        ?int $attendanceLocationId = null
    ): Employee {
        return DB::transaction(function () use ($data, $photo, $initialPlacement, $attendanceLocationId) {
            $user = User::query()->lockForUpdate()->findOrFail($data->userId);
            $this->ensureEmployeeProfile($user);

            $payload = $data->toArray();
            $payload['slug'] = $this->generateUniqueSlug($user->name);
            $payload['photo'] = $photo;
            $payload['attendance_location_id'] = $attendanceLocationId;

            $employee = $this->employeeRepository->create($payload);
            $pegawaiRole = Role::query()->where('code', 'pegawai')->firstOrFail();
            $user->roles()->syncWithoutDetaching([$pegawaiRole->id]);

            if ($initialPlacement) {
                $this->placementService->createPlacement(new EmployeePlacementData(
                    employeeId: $employee->id,
                    departmentId: $initialPlacement->departmentId,
                    positionId: $initialPlacement->positionId,
                    startDate: $initialPlacement->startDate,
                    isTemporary: $initialPlacement->isTemporary,
                    notes: $initialPlacement->notes,
                    createdBy: $initialPlacement->createdBy,
                ));
            }

            $this->syncSelfRegisteredAccount($user, $data->isActive);

            return $employee;
        });
    }

    public function update(string $slug, EmployeeData $data, ?string $photo = null): Employee
    {
        return DB::transaction(function () use ($slug, $data, $photo) {

            $employee = $this->findBySlug($slug);
            $oldUserId = $employee->user_id;
            $user = User::query()->lockForUpdate()->findOrFail($data->userId);
            $this->ensureEmployeeProfile($user);

            $payload = $data->toArray();

            if ($photo !== null) {
                $payload['photo'] = $photo;
            }

            $this->employeeRepository->update($employee, $payload);

            if ($oldUserId !== $data->userId) {
                $oldUser = User::query()->lockForUpdate()->find($oldUserId);

                if ($oldUser) {
                    $this->syncSelfRegisteredAccount($oldUser, false);
                }
            }

            $this->syncSelfRegisteredAccount($user, $data->isActive);

            return $employee->fresh();
        });
    }

    public function delete(string $slug): bool
    {
        return DB::transaction(function () use ($slug) {

            $employee = $this->findBySlug($slug);
            $this->syncSelfRegisteredAccount($employee->user, false);

            return $this->employeeRepository->delete($employee);
        });
    }

    public function restore(string $slug): bool
    {
        return DB::transaction(function () use ($slug) {

            $restored = $this->employeeRepository->restore($slug);

            if ($restored) {
                $employee = $this->findBySlug($slug);
                $this->syncSelfRegisteredAccount($employee->user, true);
            }

            return $restored;
        });
    }

    public function forceDelete(string $slug): bool
    {
        return DB::transaction(function () use ($slug) {

            $employee = $this->findBySlug($slug, withTrashed: true);
            $this->syncSelfRegisteredAccount($employee->user, false);

            return $this->employeeRepository->forceDelete($employee);
        });
    }

    protected function generateUniqueSlug(string $name): string
    {
        $slug = Str::slug($name);
        $original = $slug;
        $count = 1;

        while ($this->employeeRepository->findBySlug($slug, withTrashed: true)) {
            $slug = "{$original}-{$count}";
            $count++;
        }

        return $slug;
    }

    private function ensureEmployeeProfile(User $user): void
    {
        if (blank($user->name)) {
            throw ValidationException::withMessages([
                'user_id' => 'Akun yang dipilih harus memiliki nama profil.',
            ]);
        }
    }

    private function syncSelfRegisteredAccount(User $user, bool $isActive): void
    {
        if (! $user->is_self_registered || $user->is_active === $isActive) {
            return;
        }

        $user->forceFill(['is_active' => $isActive])->save();

        if (! $isActive) {
            $this->sessions->revoke($user);
        }
    }

    public function getDepartmentDistribution(): array
    {
        return $this->employeeRepository->getDepartmentDistribution();
    }
}
