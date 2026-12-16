<?php

namespace Modules\Schedule\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Security\Models\User;

class ScheduleChangeNotification extends Model
{
    protected $fillable = [
        'user_id',
        'ijin_request_id',
        'read_at',
    ];

    protected $casts = [
        'read_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ijinRequest(): BelongsTo
    {
        return $this->belongsTo(IjinRequest::class);
    }
}
