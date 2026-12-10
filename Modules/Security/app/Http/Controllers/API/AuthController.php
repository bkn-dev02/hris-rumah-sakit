<?php

namespace Modules\Security\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\TransientToken;
use Modules\Security\Http\Requests\Api\LoginRequest;
use Modules\Security\Services\UserService;
use Modules\Security\Services\SingleDeviceSessionService;
use Modules\Shared\Traits\ApiResponse;

class AuthController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected UserService $userService,
        protected SingleDeviceSessionService $sessions
    ) {}

    public function login(LoginRequest $request)
    {
        $user = $this->userService->findByUsername($request->username);

        if (!$user || !Hash::check($request->password, $user->password)) {
            return $this->error('Username atau password salah.', 401);
        }

        if (!$user->is_active) {
            return $this->error('Akun tidak aktif. Hubungi administrator.', 403);
        }

        $token = $this->sessions->issueMobileToken($user, $request->boolean('remember'));

        if (! $token) {
            return $this->error('Akun sedang digunakan di perangkat lain. Logout dari perangkat tersebut terlebih dahulu.', 409);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        return $this->success([
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at,
            'user'  => [
                'id'       => $user->id,
                'username' => $user->username,
                'email'    => $user->email,
                'name'     => $user->name,
            ],
        ], 'Login berhasil.');
    }

    public function logout(Request $request)
    {
        $user = $request->user();
        $token = $user->currentAccessToken();

        if (! $token || $token instanceof TransientToken) {
            return $this->error('Token mobile tidak valid.', 401);
        }

        $this->sessions->releaseMobile($user->id, (int) $token->getKey());

        return $this->success(null, 'Logout berhasil.');
    }

    public function me(Request $request)
    {
        $user = $request->user();

        return $this->success([
            'id'         => $user->id,
            'name'       => $user->name,
            'username'   => $user->username,
            'email'      => $user->email,
            'is_active'  => $user->is_active,
        ]);
    }
}
