<?php

namespace Modules\Security\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Modules\Security\Contracts\Services\ActivityLogServiceInterface;
use Modules\Security\Models\User;

class ActivityLogController extends Controller
{
    public function __construct(
        protected ActivityLogServiceInterface $activityLogService
    ) {}

    public function index(Request $request)
    {
        $filters = array_filter(
            $request->only(['log_name', 'event', 'causer_id', 'search', 'start_date', 'end_date']),
            fn ($value) => $value !== null && $value !== ''
        );
        $user = $request->user();
        $roleCodes = $user->roles()->pluck('code')->all();
        $isGlobalScope = array_intersect($roleCodes, ['super-admin', 'admin', 'hrd']) !== [];

        if (! $isGlobalScope) {
            $filters['causer_user_id'] = $user->id;
            $filters['related_employee_id'] = $user->employee?->id;
        }

        $hasDateFilter = $request->filled('start_date') || $request->filled('end_date');

        if ($hasDateFilter) {
            $activityLogs = $this->activityLogService->paginate(15, $filters);
        } else {
            $filters['start_date'] = Carbon::today()->toDateString();
            $filters['end_date'] = Carbon::today()->toDateString();
            $activityLogs = $this->activityLogService->all($filters);
        }

        $logNames = $this->activityLogService->logNames();
        $usersQuery = User::query()->orderBy('name');

        if (! $isGlobalScope) {
            $usersQuery->whereKey($user->id);
        }

        $users = $usersQuery->get(['id', 'name']);
        $eventLabels = [
            'created' => 'Ditambahkan',
            'updated' => 'Diperbarui',
            'deleted' => 'Dihapus',
        ];

        return view('security::activity-logs.index', compact('activityLogs', 'logNames', 'users', 'eventLabels', 'hasDateFilter'));
    }
}
