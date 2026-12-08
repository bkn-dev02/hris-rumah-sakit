<?php

namespace Modules\DailyReport\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyReportPhoto extends Model
{
    use HasFactory;

    protected $fillable = [
        'daily_report_id',
        'file_path',
        'sort_order',
    ];

    public function report(): BelongsTo
    {
        return $this->belongsTo(DailyReport::class, 'daily_report_id');
    }
}
