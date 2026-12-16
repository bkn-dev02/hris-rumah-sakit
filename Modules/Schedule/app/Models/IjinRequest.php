<?php

namespace Modules\Schedule\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Master\Models\Employee;
use Modules\Master\Models\Shift;
use Modules\Security\Models\User;

class IjinRequest extends Model
{
    protected $fillable = [
        'employee_id',
        'target_schedule_id',
        'replacement_schedule_id',
        'replacement_shift_id',
        'target_date',
        'replacement_date',
        'status',
        'reason',
        'rejection_reason',
        'approved_by',
        'approved_at',
    ];

    protected $casts = [
        'target_date' => 'date',
        'replacement_date' => 'date',
        'approved_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function targetSchedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class, 'target_schedule_id');
    }

    public function replacementSchedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class, 'replacement_schedule_id');
    }

    public function replacementShift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'replacement_shift_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(ScheduleChangeNotification::class);
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
}
