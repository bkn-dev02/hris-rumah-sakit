<?php

namespace Modules\Security\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Security\Models\UserNotification;

class NotificationService
{
    public function paginateForUser(int $userId, int $perPage = 20): LengthAwarePaginator
    {
        return UserNotification::query()
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function unreadCount(int $userId): int
    {
        return UserNotification::query()
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->count();
    }

    public function markRead(int $userId, int $notificationId): ?UserNotification
    {
        $notification = UserNotification::query()
            ->where('user_id', $userId)
            ->find($notificationId);

        if (! $notification) {
            return null;
        }

        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        return $notification;
    }

    public function markAllRead(int $userId): int
    {
        return UserNotification::query()
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function deleteOne(int $userId, int $notificationId): bool
    {
        $notification = UserNotification::query()
            ->where('user_id', $userId)
            ->find($notificationId);

        if (! $notification) {
            return false;
        }

        $notification->delete(); // soft delete

        return true;
    }

    public function deleteAll(int $userId): int
    {
        return UserNotification::query()
            ->where('user_id', $userId)
            ->delete(); // soft delete
    }

    /**
     * Create notification safely. Never throws to caller; failures are logged.
     */
    public function notify(int $userId, string $type, string $title, string $message, ?string $referenceType = null, $referenceId = null, array $data = [], ?string $dedupeKey = null): ?UserNotification
    {
        try {
            $payload = [
                'user_id' => $userId,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId !== null ? (int) $referenceId : null,
                'data' => $data ?: null,
                'dedupe_key' => $dedupeKey,
            ];

            if ($dedupeKey !== null) {
                $existing = UserNotification::query()
                    ->where('user_id', $userId)
                    ->where('dedupe_key', $dedupeKey)
                    ->first();
                if ($existing) {
                    return $existing;
                }
            }

            return UserNotification::query()->create($payload);
        } catch (QueryException $e) {
            // unique race: treat as deduped
            if ($dedupeKey !== null) {
                $existing = UserNotification::query()->where('user_id', $userId)->where('dedupe_key', $dedupeKey)->first();
                if ($existing) {
                    return $existing;
                }
            }
            Log::warning('Notification create failed', ['user_id' => $userId, 'type' => $type, 'error' => $e->getMessage()]);
            return null;
        } catch (\Throwable $e) {
            Log::warning('Notification create failed', ['user_id' => $userId, 'type' => $type, 'error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Dispatch after DB commit so notification is only sent when main tx succeeds.
     * If no transaction is active, sends immediately (main operation already persisted).
     */
    public function notifyAfterCommit(int $userId, string $type, string $title, string $message, ?string $referenceType = null, $referenceId = null, array $data = [], ?string $dedupeKey = null): void
    {
        $callback = function () use ($userId, $type, $title, $message, $referenceType, $referenceId, $data, $dedupeKey) {
            $this->notify($userId, $type, $title, $message, $referenceType, $referenceId, $data, $dedupeKey);
        };

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($callback);
        } else {
            $callback();
        }
    }
}
