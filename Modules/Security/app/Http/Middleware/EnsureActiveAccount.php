<?php

namespace Modules\Security\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Security\Models\User;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $isApiRequest = $request->is('api/*');

        if (! $isApiRequest) {
            Auth::shouldUse('web');
        }

        $user = $isApiRequest ? $request->user() : Auth::guard('web')->user();

        if ($user instanceof User && ! $user->is_active) {
            if ($isApiRequest) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akun tidak aktif.',
                ], 403);
            }

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        return $next($request);
    }
}
