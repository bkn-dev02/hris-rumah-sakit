<?php

namespace Modules\Salary\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalarySlipItem extends Model
{
    protected $fillable = [
        'salary_slip_id',
        'item_type',
        'name',
        'amount',
        'note',
        'source_type',
        'source_id',
        'source_date',
        'component_id',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'source_date' => 'date:Y-m-d',
            'component_id' => 'integer',
        ];
    }

    public function slip(): BelongsTo
    {
        return $this->belongsTo(SalarySlip::class, 'salary_slip_id');
    }
}
