<?php

namespace Modules\Attendance\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class AttendanceStatus extends Model
{
    use HasFactory, SoftDeletes;

    public const SYSTEM_MANAGED_CODES = [
        'HADIR',
        'ABSEN',
        'TERLAMBAT',
        'PULANG_CEPAT',
        'LUPA_CHECKOUT',
        'CUTI',
    ];

    protected $fillable = [
        'code',
        'name',
        'category',
        'determination_type',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeAutoDetermined(Builder $query): Builder
    {
        return $query->where('determination_type', 'auto');
    }

    public function scopeManualOnly(Builder $query): Builder
    {
        return $query->where('determination_type', 'manual');
    }

    public function isAutoDetermined(): bool
    {
        return $this->determination_type === 'auto';
    }
}
