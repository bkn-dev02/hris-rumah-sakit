<?php

namespace Modules\Schedule\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Schedule\Contracts\Repositories\ShiftSwapNotificationRepositoryInterface;
use Modules\Schedule\Models\ShiftSwapNotification;

class ShiftSwapNotificationRepository implements ShiftSwapNotificationRepositoryInterface
{
    public function createForUser(int $userId, int $shiftSwapRequestId, string $type): void
    {
        ShiftSwapNotification::create([
            'user_id' => $userId,
            'shift_swap_request_id' => $shiftSwapRequestId,
            'type' => $type,
        ]);
    }

    public function forUser(int $userId): Collection
    {
        return ShiftSwapNotification::query()
            ->with(['shiftSwapRequest.requester.user', 'shiftSwapRequest.peer.user'])
            ->where('user_id', $userId)
            ->orderByDesc('id')
            ->get();
    }

    public function unreadCount(int $userId): int
    {
        return ShiftSwapNotification::query()
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->count();
    }

    public function markAllReadForUser(int $userId): void
    {
        ShiftSwapNotification::query()
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
}
