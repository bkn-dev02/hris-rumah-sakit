<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Security\Services\SingleDeviceSessionService;

class LoginController extends Controller
{
    public function login(Request $request, SingleDeviceSessionService $sessions)
    {
        if ($request->isMethod('get')) {
            return view('auth.login');
        }

        $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $field = filter_var($request->input('login'), FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        if (! Auth::guard('web')->attempt([
            $field => $request->input('login'),
            'password' => $request->input('password'),
            'is_active' => true,
        ], $request->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey($request));

            throw ValidationException::withMessages([
                'login' => __('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey($request));

        $request->session()->regenerate();

        $user = $request->user();

        if (! $sessions->claimWeb($user, $request->session()->getId())) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'login' => 'Akun sedang digunakan di perangkat lain. Logout dari perangkat tersebut terlebih dahulu.',
            ]);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        if ($user->roles()->whereIn('code', ['admin', 'super-admin'])->exists()) {
            return redirect()->route('dashboard.index');
        }

        return redirect()->intended(route('dashboard.index', absolute: false));
    }

    protected function throttleKey(Request $request): string
    {
        return Str::transliterate(Str::lower($request->input('login')) . '|' . $request->ip());
    }
}
