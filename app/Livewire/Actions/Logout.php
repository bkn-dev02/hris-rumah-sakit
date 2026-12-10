<?php

namespace App\Livewire\Actions;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Modules\Security\Services\SingleDeviceSessionService;

class Logout
{
    public function __invoke(SingleDeviceSessionService $sessions)
    {
        $user = Auth::guard('web')->user();

        if ($user) {
            $sessions->releaseWeb($user->id, Session::getId());
        }

        Auth::guard('web')->logout();

        Session::invalidate();
        Session::regenerateToken();

        return redirect()->route('login');
    }
}
