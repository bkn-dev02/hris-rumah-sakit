<?php

namespace Modules\Overtime\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OvertimeAttachment extends Model
{
    protected $fillable = [
        'overtime_request_id',
        'file_path',
        'file_name',
        'mime_type',
    ];

    public function overtimeRequest(): BelongsTo
    {
        return $this->belongsTo(OvertimeRequest::class);
    }
}
