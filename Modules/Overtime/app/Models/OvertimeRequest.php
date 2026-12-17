<?php

namespace Modules\Overtime\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Master\Models\Employee;

class OvertimeRequest extends Model
{
    protected $fillable = [
        'employee_id',
        'overtime_date',
        'start_time',
        'end_time',
        'duration_minutes',
        'reason',
        'period_month',
        'status',
        'approved_amount',
        'reject_note',
        'processed_by',
        'processed_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'overtime_date' => 'date:Y-m-d',
            'approved_amount' => 'decimal:2',
            'processed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function getStatusAttribute(?string $value): ?string
    {
        if ($value === 'pending' && $this->expires_at?->isPast()) {
            return 'expired';
        }

        return $value;
    }

    public function canBeProcessed(): bool
    {
        return $this->getRawOriginal('status') === 'pending'
            && ! $this->expires_at?->isPast();
    }

    public function getDurationHoursLabelAttribute(): string
    {
        $minutes = max(0, (int) $this->duration_minutes);
        $hours = intdiv($minutes, 60);
        $remainingMinutes = $minutes % 60;

        if ($hours > 0 && $remainingMinutes > 0) {
            return $hours.' jam '.$remainingMinutes.' menit';
        }

        if ($hours > 0) {
            return $hours.' jam';
        }

        return $remainingMinutes.' menit';
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'processed_by')->withTrashed();
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(OvertimeAttachment::class);
    }
}
