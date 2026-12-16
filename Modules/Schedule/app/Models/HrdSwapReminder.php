<?php

namespace Modules\Schedule\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Security\Models\User;

class HrdSwapReminder extends Model
{
    protected $fillable = [
        'user_id',
        'remind_after',
        'last_seen_swap_id',
    ];

    protected $casts = [
        'remind_after' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
