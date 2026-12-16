<?php

namespace Modules\Schedule\Contracts\Repositories;

use Illuminate\Database\Eloquent\Collection;

interface ShiftSwapNotificationRepositoryInterface
{
    public function createForUser(int $userId, int $shiftSwapRequestId, string $type): void;

    public function forUser(int $userId): Collection;

    public function unreadCount(int $userId): int;

    public function markAllReadForUser(int $userId): void;
}
