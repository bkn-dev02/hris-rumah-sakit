<?php

namespace Modules\Master\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Attendance\Models\Attendance;
use Modules\Attendance\Models\AttendanceLocation;
use Modules\Security\Models\User;
use Modules\Master\Models\EmploymentStatus;
use Modules\Salary\Models\SalaryAllowanceChange;
use Modules\Salary\Models\SalaryHistory;

class Employee extends Model
{
    use HasFactory, SoftDeletes;

    protected $with = ['user'];

    protected $fillable = [
        'user_id',
        'slug',
        'employee_number',
        'gender',
        'place_of_birth',
        'profession',
        'national_id_number',
        'address',
        'email',
        'marital_status',
        'education_level',
        'education_major',
        'photo',
        'hire_date',
        'employment_status_id',
        'is_active',
        'attendance_location_id',
    ];

    protected function casts(): array
    {
        return [
            'hire_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    protected bool $placementLoaded = false;
    protected ?EmployeePlacement $cachedPlacement = null;

    protected bool $shiftScheduleLoaded = false;
    protected ?EmployeeShiftSchedule $cachedShiftSchedule = null;

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function getNameAttribute(): ?string
    {
        return $this->user?->name;
    }

    public function getDateOfBirthAttribute(): ?\Illuminate\Support\Carbon
    {
        return $this->user?->date_of_birth;
    }

    public function getPhoneAttribute(): ?string
    {
        return $this->user?->phone;
    }

    public function employmentStatus(): BelongsTo
    {
        return $this->belongsTo(EmploymentStatus::class);
    }

    public function placements(): HasMany
    {
        return $this->hasMany(EmployeePlacement::class);
    }

    public function currentPlacement(): ?EmployeePlacement
    {
        return $this->placements()->active()->latest('start_date')->first();
    }

    public function currentDepartment(): ?Department
    {
        return $this->currentPlacement()?->department;
    }

    public function currentPosition(): ?Position
    {
        return $this->currentPlacement()?->position;
    }

    public function getPositionAttribute(): ?string
    {
        return $this->currentPosition()?->name;
    }

    public function getWorkDurationAttribute(): string
    {
        if (!$this->hire_date) {
            return '-';
        }

        $startDate = $this->hire_date->copy()->startOfDay();
        $today = now()->startOfDay();

        if ($startDate->gt($today)) {
            return '-';
        }

        $diffInDays = $startDate->diffInDays($today);

        if ($diffInDays >= 365) {
            $years = intdiv($diffInDays, 365);
            $remainingDays = $diffInDays % 365;
            $months = intdiv($remainingDays, 30);

            return $months > 0 ? "{$years} tahun {$months} bulan" : "{$years} tahun";
        }

        if ($diffInDays >= 30) {
            $months = intdiv($diffInDays, 30);
            $remainingDays = $diffInDays % 30;
            $weeks = intdiv($remainingDays, 7);

            return $weeks > 0 ? "{$months} bulan {$weeks} minggu" : "{$months} bulan";
        }

        if ($diffInDays >= 7) {
            $weeks = intdiv($diffInDays, 7);

            return "{$weeks} minggu";
        }

        return "{$diffInDays} hari";
    }

    public function currentShiftSchedule(): ?EmployeeShiftSchedule
    {
        return $this->shiftSchedules()->active()->latest('start_date')->first();
    }

    public function currentShift(): ?Shift
    {
        return $this->currentShiftSchedule()?->shift;
    }

    public function forgetPlacementCache(): void
    {
        $this->placementLoaded = false;
        $this->cachedPlacement = null;
    }

    public function forgetShiftScheduleCache(): void
    {
        $this->shiftScheduleLoaded = false;
        $this->cachedShiftSchedule = null;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrderByName(Builder $query): Builder
    {
        return $query
            ->orderBy(
                User::query()->select('name')->whereColumn('users.id', 'employees.user_id'),
                'asc'
            )
            ->orderBy('employees.id', 'asc');
    }

    public function shiftSchedules(): HasMany
    {
        return $this->hasMany(EmployeeShiftSchedule::class);
    }

    public function activeShiftFor(string $date): ?Shift
    {
        $schedule = $this->shiftSchedules()
            ->where('start_date', '<=', $date)
            ->where(function ($q) use ($date) {
                $q->whereNull('end_date')->orWhere('end_date', '>=', $date);
            })
            ->latest('start_date')
            ->first();

        return $schedule?->shift;
    }

    public function attendanceLocation(): BelongsTo
    {
        return $this->belongsTo(AttendanceLocation::class, 'attendance_location_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function salaryHistories(): HasMany
    {
        return $this->hasMany(SalaryHistory::class);
    }

    public function salaryAllowanceChanges(): HasMany
    {
        return $this->hasMany(SalaryAllowanceChange::class);
    }

    public function directSupervisor(): ?Employee
    {
        $myPlacement = $this->currentPlacement();
        if (! $myPlacement) {
            return null;
        }

        $myLevel = $myPlacement->position->level;
        $department = $myPlacement->department;
        $guard = 0;

        while ($department) {
            $higherPlacement = EmployeePlacement::query()
                ->active()
                ->where('department_id', $department->id)
                ->where('employee_id', '!=', $this->id)
                ->whereHas('position', fn($q) => $q->where('level', '>', $myLevel))
                ->whereHas('employee')
                ->with('position')
                ->get()
                ->sortBy(fn($placement) => $placement->position->level)
                ->first();

            if ($higherPlacement) {
                return $higherPlacement->employee;
            }

            $department = $department->parent;

            if (++$guard > 50) {
                throw new \RuntimeException('Struktur departemen terlalu dalam atau terjadi siklus.');
            }
        }

        return null;
    }
}
