<?php

namespace Modules\Schedule\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Schedule\Contracts\Repositories\ScheduleChangeNotificationRepositoryInterface;
use Modules\Schedule\Models\IjinRequest;
use Modules\Schedule\Models\ScheduleChangeNotification;

class ScheduleChangeNotificationRepository implements ScheduleChangeNotificationRepositoryInterface
{
    public function createForUsers(IjinRequest $request, array $userIds): void
    {
        foreach (array_unique($userIds) as $userId) {
            ScheduleChangeNotification::firstOrCreate([
                'user_id' => $userId,
                'ijin_request_id' => $request->id,
            ]);
        }
    }

    public function unreadForUser(int $userId): Collection
    {
        return ScheduleChangeNotification::query()
            ->with([
                'ijinRequest.employee' => fn($query) => $query->withTrashed(),
                'ijinRequest.targetSchedule.shift',
                'ijinRequest.replacementSchedule',
                'ijinRequest.replacementShift',
            ])
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->orderBy('id')
            ->get();
    }

    public function markAllReadForUser(int $userId): void
    {
        ScheduleChangeNotification::query()
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
}
