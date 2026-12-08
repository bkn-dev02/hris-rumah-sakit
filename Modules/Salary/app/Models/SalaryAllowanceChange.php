<?php

namespace Modules\Salary\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Modules\Master\Models\Employee;

class SalaryAllowanceChange extends Model
{
    protected $fillable = [
        'employee_id',
        'allowance_type_id',
        'action',
        'amount',
        'effective_from',
        'recorded_by',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'effective_from' => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Salary allowance history records are immutable.'));
        static::deleting(fn () => throw new LogicException('Salary allowance history records cannot be deleted.'));
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function allowanceType(): BelongsTo
    {
        return $this->belongsTo(SalaryAllowanceType::class, 'allowance_type_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'recorded_by')->withTrashed();
    }
}
