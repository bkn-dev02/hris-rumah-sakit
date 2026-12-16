<?php

namespace Modules\Schedule\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Master\Models\Employee;
use Modules\Master\Models\Shift;
use Modules\Security\Models\User;

class ShiftSwapRequest extends Model
{
    protected $fillable = [
        'type',
        'requester_employee_id',
        'peer_employee_id',
        'requester_target_schedule_id',
        'requester_replacement_schedule_id',
        'requester_target_shift_id',
        'peer_replacement_shift_id',
        'target_date',
        'replacement_date',
        'status',
        'reason',
        'peer_rejection_reason',
        'hrd_rejection_reason',
        'peer_responded_at',
        'processed_by',
        'approved_at',
    ];

    protected $casts = [
        'target_date' => 'date',
        'replacement_date' => 'date',
        'peer_responded_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    public const ACTIVE_STATUSES = ['pending_peer', 'pending_hrd'];

    public function requester(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'requester_employee_id');
    }

    public function peer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'peer_employee_id');
    }

    public function requesterTargetSchedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class, 'requester_target_schedule_id');
    }

    public function requesterReplacementSchedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class, 'requester_replacement_schedule_id');
    }

    public function requesterTargetShift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'requester_target_shift_id');
    }

    public function peerReplacementShift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'peer_replacement_shift_id');
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(ShiftSwapNotification::class);
    }

    public function isPendingPeer(): bool
    {
        return $this->status === 'pending_peer';
    }

    public function isPendingHrd(): bool
    {
        return $this->status === 'pending_hrd';
    }
}
