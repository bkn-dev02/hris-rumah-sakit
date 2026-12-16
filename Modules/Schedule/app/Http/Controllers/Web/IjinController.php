<?php

namespace Modules\Schedule\Http\Controllers\Web;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Master\Models\Department;
use Modules\Master\Models\Shift;
use Modules\Schedule\Contracts\Services\IjinServiceInterface;
use Modules\Schedule\Contracts\Services\ScheduleServiceInterface;
use Modules\Schedule\Exceptions\IjinException;
use Modules\Schedule\Models\IjinRequest;

class IjinController extends Controller
{
    public function __construct(
        protected IjinServiceInterface $ijinService,
        protected ScheduleServiceInterface $scheduleService,
    ) {}

    public function index(Request $request)
    {
        $this->guardManagement($request);

        $filters = $request->validate([
            'status' => ['nullable', 'in:pending,approved,rejected'],
            'month' => ['nullable', 'date_format:Y-m'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
        ]);

        $requests = $this->ijinService->paginateForManagement(array_filter($filters));
        $shifts = Shift::query()->where('is_active', true)->orderBy('start_time')->get();
        $departments = Department::query()->orderBy('name')->get();
        $coverage = $this->buildCoverage($requests, $shifts);

        return view('schedule::ijin.index', compact('requests', 'shifts', 'departments', 'coverage', 'filters'));
    }

    public function options(Request $request)
    {
        $employee = $request->user()->employee;

        if (! $employee) {
            abort(403, 'Akun Anda tidak terhubung dengan data pegawai.');
        }

        $validated = $request->validate([
            'year' => ['required', 'integer', 'between:1900,2100'],
            'month' => ['required', 'integer', 'between:1,12'],
        ]);

        $options = $this->ijinService->optionsForEmployee($employee->id, $validated['year'], $validated['month']);

        return response()->json([
            'work' => $options['work']->map(fn($schedule) => [
                'id' => $schedule->id,
                'date' => $schedule->date->toDateString(),
                'label' => $schedule->date->locale('id')->translatedFormat('l, d F')
                    .' — '.($schedule->shift?->name ?? '-')
                    .($schedule->shift ? ' ('.$schedule->shift->start_time->format('H:i').'-'.$schedule->shift->end_time->format('H:i').')' : ''),
            ])->values(),
            'libur' => $options['libur']->map(fn($schedule) => [
                'id' => $schedule->id,
                'date' => $schedule->date->toDateString(),
                'label' => $schedule->date->locale('id')->translatedFormat('l, d F').' — Libur',
            ])->values(),
        ]);
    }

    public function submit(Request $request)
    {
        $employee = $request->user()->employee;

        if (! $employee) {
            abort(403, 'Akun Anda tidak terhubung dengan data pegawai.');
        }

        $validated = $request->validate([
            'target_schedule_id' => ['required', 'integer', 'exists:schedules,id'],
            'replacement_schedule_id' => ['required', 'integer', 'exists:schedules,id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->ijinService->submit(
                $employee->id,
                $validated['target_schedule_id'],
                $validated['replacement_schedule_id'],
                $validated['reason'] ?? null,
            );
        } catch (IjinException $exception) {
            return back()->with('error', $exception->getMessage())->withInput();
        }

        return redirect()->route('schedule.monthly-grid.personal')
            ->with('success', 'Pengajuan ijin berhasil dikirim dan menunggu persetujuan HRD.');
    }

    public function approve(Request $request, IjinRequest $ijinRequest)
    {
        $this->guardManagement($request);

        $validated = $request->validate([
            'replacement_shift_id' => ['required', 'integer', 'exists:shifts,id'],
        ]);

        try {
            $this->ijinService->approve(
                $ijinRequest->id,
                $request->user()->id,
                $validated['replacement_shift_id'],
            );
        } catch (IjinException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('schedule.ijin.index')
            ->with('success', 'Pengajuan ijin disetujui. Jadwal pegawai sudah diperbarui.');
    }

    public function reject(Request $request, IjinRequest $ijinRequest)
    {
        $this->guardManagement($request);

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->ijinService->reject(
                $ijinRequest->id,
                $request->user()->id,
                $validated['rejection_reason'],
            );
        } catch (IjinException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('schedule.ijin.index')
            ->with('success', 'Pengajuan ijin ditolak.');
    }

    public function markNotificationsRead(Request $request)
    {
        $this->ijinService->markNotificationsRead($request->user()->id);

        return response()->json(['success' => true]);
    }

    protected function guardManagement(Request $request): void
    {
        abort_unless(
            $request->user()->roles()->whereIn('code', ['hrd', 'admin', 'super-admin'])->exists(),
            403,
            'Hanya HRD dan Admin yang dapat mengakses halaman ini.'
        );
    }

    protected function buildCoverage($requests, $shifts): array
    {
        $shiftById = $shifts->keyBy('id');
        $coverage = [];

        foreach ($requests->where('status', 'pending') as $request) {
            $departmentId = $request->employee?->currentDepartment()?->id;
            $label = function (Carbon $date) use ($departmentId, $shiftById) {
                return collect($this->scheduleService->getDistribution($date, $date, $departmentId))
                    ->map(function ($row) use ($shiftById) {
                        $shift = $shiftById->get($row['shift_id']);
                        return ($shift?->name ?? 'Tanpa shift').': '.$row['employee_count'].' orang';
                    })
                    ->implode(', ');
            };

            $coverage[$request->id] = [
                'target' => $label($request->target_date),
                'replacement' => $label($request->replacement_date),
            ];
        }

        return $coverage;
    }
}
