<?php

namespace Modules\Security\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\NewAccessToken;
use Modules\Security\Models\User;
use Modules\Security\Models\UserActiveSession;

class SingleDeviceSessionService
{
    public function recordWebSession(User $user, string $sessionId): void
    {
        DB::transaction(function () use ($user, $sessionId): void {
            $lockedUser = User::query()->lockForUpdate()->find($user->id);

            if (! $lockedUser || ! $lockedUser->is_active) {
                return;
            }

            UserActiveSession::updateOrCreate(
                ['user_id' => $lockedUser->id],
                [
                    'channel' => 'web',
                    'session_id' => $sessionId,
                    'token_id' => null,
                    'expires_at' => null,
                    'revoked_at' => null,
                ]
            );
        });
    }

    public function issueMobileToken(User $user, bool $remember): ?NewAccessToken
    {
        return DB::transaction(function () use ($user, $remember): ?NewAccessToken {
            $lockedUser = User::query()->lockForUpdate()->find($user->id);

            if (! $lockedUser || ! $lockedUser->is_active) {
                return null;
            }

            $expiresAt = now()->addDays($remember ? 30 : 1);
            $token = $lockedUser->createToken('mobile', ['*'], $expiresAt);

            UserActiveSession::updateOrCreate(
                ['user_id' => $lockedUser->id],
                [
                    'channel' => 'mobile',
                    'session_id' => null,
                    'token_id' => $token->accessToken->getKey(),
                    'expires_at' => $expiresAt,
                    'revoked_at' => null,
                ]
            );

            return $token;
        });
    }

    public function releaseWeb(int $userId, string $sessionId): void
    {
        UserActiveSession::query()
            ->where('user_id', $userId)
            ->where('channel', 'web')
            ->where('session_id', $sessionId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    public function releaseMobile(int $userId, int $tokenId): void
    {
        DB::transaction(function () use ($userId, $tokenId): void {
            $user = User::query()->find($userId);

            if (! $user) {
                throw new ModelNotFoundException('User tidak ditemukan.');
            }

            $user->tokens()->whereKey($tokenId)->delete();

            UserActiveSession::query()
                ->where('user_id', $userId)
                ->where('channel', 'mobile')
                ->where('token_id', $tokenId)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
        });
    }

    public function revoke(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $lockedUser = User::query()->lockForUpdate()->find($user->id);

            if (! $lockedUser) {
                return;
            }

            $lockedUser->tokens()->delete();
            $lockedUser->forceFill(['remember_token' => null])->save();

            UserActiveSession::query()
                ->where('user_id', $lockedUser->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
        });
    }

}
