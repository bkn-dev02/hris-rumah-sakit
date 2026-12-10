<?php

namespace Modules\Security\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\TransientToken;
use Modules\Security\Models\User;
use Modules\Security\Services\SingleDeviceSessionService;
use Symfony\Component\HttpFoundation\Response;

class EnsureSingleDeviceSession
{
    public function __construct(
        protected SingleDeviceSessionService $sessions
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $isApiRequest = $request->is('api/*');

        if (! $isApiRequest) {
            Auth::shouldUse('web');
        }

        $user = $isApiRequest ? $request->user() : Auth::guard('web')->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        if ($isApiRequest) {
            if (! $user->is_active) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akun tidak aktif.',
                ], 403);
            }

            $token = $user->currentAccessToken();

            if (! $token || $token instanceof TransientToken || ! $this->sessions->isCurrentMobileToken($user, (int) $token->getKey())) {
                return response()->json([
                    'success' => false,
                    'message' => 'Sesi tidak valid atau telah dicabut.',
                ], 401);
            }

            return $next($request);
        }

        if (! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        if (! $this->sessions->isCurrentWebSession($user, $request->session()->getId())) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'login' => 'Sesi akun ini telah digunakan atau dicabut dari perangkat lain.',
            ]);
        }

        return $next($request);
    }
}
