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

        $sessions->recordWebSession($user, $request->session()->getId());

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
