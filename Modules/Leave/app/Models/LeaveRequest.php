<?php

namespace Modules\Leave\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Master\Models\Employee;

class LeaveRequest extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'employee_id',
        'replacement_employee_id',
        'leave_type_id',
        'start_date',
        'end_date',
        'total_days',
        'reason',
        'attachment',
        'status',
        'adjustment_note',
    ];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date'   => 'date:Y-m-d',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function replacementEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'replacement_employee_id');
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(LeaveRequestApproval::class)->orderBy('sequence');
    }

    public function currentApproval(): ?LeaveRequestApproval
    {
        return $this->approvals->firstWhere('status', 'pending');
    }

    public function isPendingApprovalBy(Employee $employee): bool
    {
        $current = $this->currentApproval();

        return $current && $current->isEligibleApprover($employee);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'approved' => 'Disetujui',
            'rejected' => 'Ditolak',
            'cancelled' => 'Dibatalkan',
            default => $this->currentApproval()
                ? 'Menunggu persetujuan ' . $this->approverLabel($this->currentApproval()->approver)
                : 'Menunggu persetujuan',
        };
    }

    protected function approverLabel(?Employee $approver): string
    {
        if (! $approver) {
            return 'Pegawai (nonaktif)';
        }

        $position = $approver->currentPosition()?->name;
        $department = $approver->currentDepartment()?->name;
        $roleLabel = trim("{$position} {$department}");

        return $roleLabel !== '' ? "{$roleLabel} — {$approver->name}" : $approver->name;
    }
}
