<?php

namespace Modules\Schedule\Contracts\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Schedule\Models\IjinRequest;

interface ScheduleChangeNotificationRepositoryInterface
{
    public function createForUsers(IjinRequest $request, array $userIds): void;

    public function unreadForUser(int $userId): Collection;

    public function markAllReadForUser(int $userId): void;
}
