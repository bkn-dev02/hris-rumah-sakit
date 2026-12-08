<?php

namespace Modules\Salary\Models;

use Illuminate\Database\Eloquent\Model;

class SalaryDeductionType extends Model
{
    protected $fillable = ['code', 'name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
