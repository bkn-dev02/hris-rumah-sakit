<?php

namespace Modules\Salary\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Master\Models\Employee;

class SalarySlip extends Model
{
    protected $fillable = [
        'employee_id',
        'period_month',
        'status',
        'base_salary',
        'total_allowances',
        'total_overtime',
        'total_deductions',
        'prepared_by',
        'published_by',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'base_salary' => 'decimal:2',
            'total_allowances' => 'decimal:2',
            'total_overtime' => 'decimal:2',
            'total_deductions' => 'decimal:2',
            'published_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalarySlipItem::class);
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(SalarySlipAdjustment::class);
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'published_by')->withTrashed();
    }

    public function getTotalAttribute(): float
    {
        $adjustments = $this->relationLoaded('adjustments')
            ? $this->adjustments
            : $this->adjustments()->get(['amount']);
        $adjustmentCents = $adjustments->sum(
            fn (SalarySlipAdjustment $adjustment) => self::toCents($adjustment->amount)
        );
        $totalCents = self::toCents($this->base_salary)
            + self::toCents($this->total_allowances)
            + self::toCents($this->total_overtime)
            - self::toCents($this->total_deductions)
            + $adjustmentCents;

        return $totalCents / 100;
    }

    protected static function toCents(string|float|int|null $value): int
    {
        $numeric = (float) $value;
        $amount = number_format(abs($numeric), 2, '.', '');
        [$whole, $fraction] = explode('.', $amount);
        $cents = ((int) $whole * 100) + (int) $fraction;

        return $numeric < 0 ? -$cents : $cents;
    }
}
