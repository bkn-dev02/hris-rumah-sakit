<?php

namespace Modules\Security\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Modules\Security\Http\Requests\Api\RegisterRequest;
use Modules\Security\Services\RegistrationService;
use Modules\Shared\Traits\ApiResponse;

class RegistrationController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected RegistrationService $registrationService
    ) {}

    public function store(RegisterRequest $request)
    {
        $user = $this->registrationService->register($request->validated());

        return $this->success([
            'username' => $user->username,
            'email' => $user->email,
            'is_active' => $user->is_active,
            'status' => 'pending_hr_approval',
        ], 'Registrasi berhasil. Akun menunggu aktivasi HRD.', 201);
    }
}
