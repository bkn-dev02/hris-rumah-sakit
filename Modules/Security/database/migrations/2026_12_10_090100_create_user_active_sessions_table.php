<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Security\Models\User;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_active_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('channel', 10);
            $table->string('session_id')->nullable()->unique();
            $table->unsignedBigInteger('token_id')->nullable()->unique();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        $candidates = [];
        $sessionCutoff = now()->subMinutes((int) config('session.lifetime', 120))->timestamp;

        if (Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'user_id')) {
            DB::table('sessions')
                ->whereNotNull('user_id')
                ->where('last_activity', '>=', $sessionCutoff)
                ->orderBy('last_activity')
                ->get(['id', 'user_id', 'last_activity'])
                ->each(function (object $session) use (&$candidates): void {
                    $candidates[$session->user_id] = [
                        'channel' => 'web',
                        'session_id' => $session->id,
                        'token_id' => null,
                        'expires_at' => null,
                        'activity_at' => (int) $session->last_activity,
                    ];
                });
        }

        if (Schema::hasTable('personal_access_tokens') && Schema::hasColumn('personal_access_tokens', 'expires_at')) {
            DB::table('personal_access_tokens')
                ->where('tokenable_type', User::class)
                ->where(function ($query) {
                    $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
                })
                ->orderBy('created_at')
                ->get(['id', 'tokenable_id', 'created_at', 'expires_at'])
                ->each(function (object $token) use (&$candidates): void {
                    $activityAt = Carbon::parse($token->created_at)->timestamp;
                    $candidate = $candidates[$token->tokenable_id] ?? null;

                    if ($candidate !== null && $candidate['activity_at'] > $activityAt) {
                        return;
                    }

                    $candidates[$token->tokenable_id] = [
                        'channel' => 'mobile',
                        'session_id' => null,
                        'token_id' => $token->id,
                        'expires_at' => $token->expires_at,
                        'activity_at' => $activityAt,
                    ];
                });
        }

        foreach ($candidates as $userId => $candidate) {
            DB::table('user_active_sessions')->insert([
                'user_id' => $userId,
                'channel' => $candidate['channel'],
                'session_id' => $candidate['session_id'],
                'token_id' => $candidate['token_id'],
                'expires_at' => $candidate['expires_at'],
                'revoked_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_active_sessions');
    }
};
