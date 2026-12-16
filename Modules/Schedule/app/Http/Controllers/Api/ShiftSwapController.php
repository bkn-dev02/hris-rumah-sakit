<?php

namespace Modules\Schedule\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Modules\Master\Models\Shift;
use Modules\Schedule\Contracts\Services\ShiftSwapServiceInterface;
use Modules\Schedule\Exceptions\ShiftSwapException;
use Modules\Schedule\Http\Resources\ShiftSwapResource;
use Modules\Schedule\Models\Schedule;
use Modules\Shared\Traits\ApiResponse;

class ShiftSwapController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected ShiftSwapServiceInterface $shiftSwapService
    ) {}

    public function options(Request $request)
    {
        $employee = $this->resolveEmployee($request);

        $validator = validator($request->only(['month']), [
            'month' => ['nullable', 'date_format:Y-m'],
        ], [
            'month.date_format' => 'Parameter month harus berformat YYYY-MM.',
        ]);

        if ($validator->fails()) {
            return $this->error($validator->errors()->first(), 422, $validator->errors());
        }

        $monthInput = $request->input('month') ?: now()->format('Y-m');
        [$year, $month] = array_map('intval', explode('-', $monthInput));

        $options = $this->shiftSwapService->optionsForEmployee($employee->id, $year, $month);

        return $this->success([
            'month' => $monthInput,
            'target_dates' => $options['work']->map(fn ($schedule) => [
                'schedule_id' => $schedule->id,
                'date' => $schedule->date->format('Y-m-d'),
                'shift' => $this->formatShift($schedule->shift),
            ])->values()->all(),
        ], 'Opsi tukar shift ditemukan.');
    }

    public function candidates(Request $request)
    {
        $employee = $this->resolveEmployee($request);

        $validator = validator($request->only(['target_date', 'type']), [
            'target_date' => ['required', 'date_format:Y-m-d'],
            'type' => ['nullable', 'in:cross_day,same_day'],
        ], [
            'target_date.required' => 'Tanggal tujuan wajib diisi.',
            'target_date.date_format' => 'Tanggal tujuan harus berformat YYYY-MM-DD.',
            'type.in' => 'Jenis tukar shift harus salah satu dari: cross_day, same_day.',
        ]);

        if ($validator->fails()) {
            return $this->error($validator->errors()->first(), 422, $validator->errors());
        }

        $targetDate = Carbon::createFromFormat('Y-m-d', $request->input('target_date'));

        try {
            $candidates = $this->shiftSwapService->candidatesForTarget(
                $employee->id,
                $targetDate,
                $request->input('type') ?: 'cross_day'
            );
        } catch (ShiftSwapException $exception) {
            return $this->error($exception->getMessage(), 422);
        }

        $peerShifts = Schedule::query()
            ->whereIn('employee_id', $candidates->pluck('id'))
            ->whereDate('date', $targetDate->toDateString())
            ->with('shift')
            ->get()
            ->keyBy('employee_id');

        return $this->success($candidates->map(fn ($peer) => [
            'employee_id' => $peer->id,
            'name' => $peer->user?->name,
            'position' => $peer->currentPosition()?->name,
            'level' => $peer->currentPosition()?->level,
            'department' => $peer->currentDepartment() ? [
                'id' => $peer->currentDepartment()->id,
                'name' => $peer->currentDepartment()->name,
            ] : null,
            'shift' => $this->formatShift($peerShifts->get($peer->id)?->shift),
        ])->values()->all(), 'Kandidat rekan tukar shift ditemukan.');
    }

    public function replacementOptions(Request $request)
    {
        $employee = $this->resolveEmployee($request);

        $validator = validator($request->only(['target_date', 'peer_employee_id', 'type']), [
            'target_date' => ['required', 'date_format:Y-m-d'],
            'peer_employee_id' => ['required', 'integer'],
            'type' => ['nullable', 'in:cross_day,same_day'],
        ], [
            'target_date.required' => 'Tanggal tujuan wajib diisi.',
            'target_date.date_format' => 'Tanggal tujuan harus berformat YYYY-MM-DD.',
            'peer_employee_id.required' => 'Rekan tukar shift wajib dipilih.',
            'peer_employee_id.integer' => 'Rekan tukar shift harus berupa ID pegawai.',
            'type.in' => 'Jenis tukar shift harus salah satu dari: cross_day, same_day.',
        ]);

        if ($validator->fails()) {
            return $this->error($validator->errors()->first(), 422, $validator->errors());
        }

        if ($request->input('type') === 'same_day') {
            return $this->error('Opsi tanggal pengganti hanya tersedia untuk tukar shift lintas hari.', 422);
        }

        try {
            $options = $this->shiftSwapService->replacementOptions(
                $employee->id,
                (int) $request->input('peer_employee_id'),
                Carbon::createFromFormat('Y-m-d', $request->input('target_date'))
            );
        } catch (ShiftSwapException $exception) {
            return $this->error($exception->getMessage(), 422);
        }

        return $this->success(collect($options)->map(fn ($option) => [
            'date' => $option['date']->format('Y-m-d'),
            'requester_type' => 'libur',
            'peer_schedule_id' => $option['peer_schedule']?->id,
            'peer_shift' => $this->formatShift($option['peer_shift']),
        ])->values()->all(), 'Opsi tanggal pengganti ditemukan.');
    }

    public function store(Request $request)
    {
        $employee = $this->resolveEmployee($request);

        $validator = validator($request->only(['type', 'target_date', 'replacement_date', 'peer_employee_id', 'reason']), [
            'type' => ['nullable', 'in:cross_day,same_day'],
            'target_date' => ['required', 'date_format:Y-m-d'],
            'replacement_date' => ['nullable', 'date_format:Y-m-d'],
            'peer_employee_id' => ['required', 'integer'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'type.in' => 'Jenis tukar shift harus salah satu dari: cross_day, same_day.',
            'target_date.required' => 'Tanggal tujuan wajib diisi.',
            'target_date.date_format' => 'Tanggal tujuan harus berformat YYYY-MM-DD.',
            'replacement_date.date_format' => 'Tanggal pengganti harus berformat YYYY-MM-DD.',
            'peer_employee_id.required' => 'Rekan tukar shift wajib dipilih.',
            'peer_employee_id.integer' => 'Rekan tukar shift harus berupa ID pegawai.',
            'reason.max' => 'Alasan maksimal 500 karakter.',
        ]);

        if ($validator->fails()) {
            return $this->error($validator->errors()->first(), 422, $validator->errors());
        }

        $validated = $validator->validated();
        $type = $validated['type'] ?? 'cross_day';

        if ($type === 'cross_day' && empty($validated['replacement_date'] ?? null)) {
            return $this->error('Tanggal pengganti wajib diisi untuk tukar shift lintas hari.', 422);
        }

        if ($type === 'same_day' && ! empty($validated['replacement_date'] ?? null)) {
            return $this->error('Tanggal pengganti harus kosong untuk tukar shift satu hari.', 422);
        }

        try {
            $swap = $this->shiftSwapService->submit(
                $employee->id,
                (int) $validated['peer_employee_id'],
                Carbon::createFromFormat('Y-m-d', $validated['target_date']),
                ! empty($validated['replacement_date'] ?? null)
                    ? Carbon::createFromFormat('Y-m-d', $validated['replacement_date'])
                    : null,
                $validated['reason'] ?? null,
                $type,
            );
        } catch (ShiftSwapException $exception) {
            return $this->error($exception->getMessage(), 422);
        }

        $swap->load(['requester.user', 'peer.user', 'requesterTargetShift', 'peerReplacementShift', 'processor']);

        return $this->success(
            new ShiftSwapResource($swap),
            'Pengajuan tukar shift berhasil dikirim dan menunggu respons rekan.',
            201
        );
    }

    public function index(Request $request)
    {
        $employee = $this->resolveEmployee($request);

        $validator = validator($request->only(['role', 'status']), [
            'role' => ['nullable', 'in:requester,peer'],
            'status' => ['nullable', 'in:pending_peer,pending_hrd,approved,rejected_peer,rejected_hrd,cancelled,expired'],
        ], [
            'role.in' => 'Parameter role harus salah satu dari: requester, peer.',
            'status.in' => 'Parameter status tidak dikenal.',
        ]);

        if ($validator->fails()) {
            return $this->error($validator->errors()->first(), 422, $validator->errors());
        }

        $requests = ($request->input('role') === 'peer'
            ? $this->shiftSwapService->forPeer($employee->id)
            : $this->shiftSwapService->forRequester($employee->id))
            ->when($request->filled('status'), fn ($collection) => $collection->where('status', $request->input('status')))
            ->values();

        return $this->success(
            ShiftSwapResource::collection($requests),
            'Riwayat pengajuan tukar shift ditemukan.'
        );
    }

    public function show(Request $request, int $id)
    {
        $employee = $this->resolveEmployee($request);
        $swap = $this->shiftSwapService->findForRelated($employee->id, $id);

        if (! $swap) {
            return $this->error('Pengajuan tukar shift tidak ditemukan.', 404);
        }

        return $this->success(new ShiftSwapResource($swap), 'Detail pengajuan tukar shift ditemukan.');
    }

    public function accept(Request $request, int $id)
    {
        $employee = $this->resolveEmployee($request);
        $swap = $this->findRelatedOrFail($employee->id, $id);

        if (! $swap) {
            return $this->error('Pengajuan tukar shift tidak ditemukan.', 404);
        }

        if ($swap->peer_employee_id !== $employee->id) {
            return $this->error('Hanya rekan yang dapat merespons pengajuan ini.', 422);
        }

        try {
            $updated = $this->shiftSwapService->peerAccept($swap->id, $employee->id);
        } catch (ShiftSwapException $exception) {
            return $this->error($exception->getMessage(), 422);
        }

        $updated->load(['requester.user', 'peer.user', 'requesterTargetShift', 'peerReplacementShift', 'processor']);

        return $this->success(new ShiftSwapResource($updated), 'Anda menyetujui tukar shift. Pengajuan diteruskan ke HRD.');
    }

    public function reject(Request $request, int $id)
    {
        $employee = $this->resolveEmployee($request);
        $swap = $this->findRelatedOrFail($employee->id, $id);

        if (! $swap) {
            return $this->error('Pengajuan tukar shift tidak ditemukan.', 404);
        }

        if ($swap->peer_employee_id !== $employee->id) {
            return $this->error('Hanya rekan yang dapat merespons pengajuan ini.', 422);
        }

        $validator = validator($request->only(['reason']), [
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'reason.max' => 'Alasan maksimal 500 karakter.',
        ]);

        if ($validator->fails()) {
            return $this->error($validator->errors()->first(), 422, $validator->errors());
        }

        try {
            $updated = $this->shiftSwapService->peerReject($swap->id, $employee->id, $request->input('reason'));
        } catch (ShiftSwapException $exception) {
            return $this->error($exception->getMessage(), 422);
        }

        $updated->load(['requester.user', 'peer.user', 'requesterTargetShift', 'peerReplacementShift', 'processor']);

        return $this->success(new ShiftSwapResource($updated), 'Pengajuan tukar shift ditolak.');
    }

    public function cancel(Request $request, int $id)
    {
        $employee = $this->resolveEmployee($request);
        $swap = $this->findRelatedOrFail($employee->id, $id);

        if (! $swap) {
            return $this->error('Pengajuan tukar shift tidak ditemukan.', 404);
        }

        if ($swap->requester_employee_id !== $employee->id) {
            return $this->error('Hanya pemohon yang dapat membatalkan pengajuan ini.', 422);
        }

        try {
            $updated = $this->shiftSwapService->cancel($swap->id, $employee->id);
        } catch (ShiftSwapException $exception) {
            return $this->error($exception->getMessage(), 422);
        }

        $updated->load(['requester.user', 'peer.user', 'requesterTargetShift', 'peerReplacementShift', 'processor']);

        return $this->success(new ShiftSwapResource($updated), 'Pengajuan tukar shift dibatalkan.');
    }

    public function unreadCount(Request $request)
    {
        $employee = $this->resolveEmployee($request);

        return $this->success([
            'pending_incoming_count' => $this->shiftSwapService->pendingIncomingCount($employee->id),
            'unread_notification_count' => $this->shiftSwapService->unreadNotificationCount($request->user()->id),
        ], 'Jumlah tukar shift ditemukan.');
    }

    public function notifications(Request $request)
    {
        $this->resolveEmployee($request);

        $notifications = $this->shiftSwapService->notificationsFor($request->user()->id);

        return $this->success($notifications->map(fn ($notification) => [
            'id' => $notification->id,
            'type' => $notification->type,
            'read_at' => $notification->read_at?->toISOString(),
            'created_at' => $notification->created_at?->toISOString(),
            'shift_swap' => [
                'id' => $notification->shift_swap_request_id,
                'status' => $notification->shiftSwapRequest?->status,
                'target_date' => $notification->shiftSwapRequest?->target_date?->format('Y-m-d'),
                'replacement_date' => $notification->shiftSwapRequest?->replacement_date?->format('Y-m-d'),
                'requester_name' => $notification->shiftSwapRequest?->requester?->user?->name,
                'peer_name' => $notification->shiftSwapRequest?->peer?->user?->name,
            ],
        ])->values()->all(), 'Notifikasi tukar shift ditemukan.');
    }

    public function markAllNotificationsRead(Request $request)
    {
        $this->resolveEmployee($request);
        $this->shiftSwapService->markNotificationsRead($request->user()->id);

        return $this->success(null, 'Semua notifikasi tukar shift ditandai terbaca.');
    }

    protected function findRelatedOrFail(int $employeeId, int $id)
    {
        return $this->shiftSwapService->findForRelated($employeeId, $id);
    }

    protected function resolveEmployee(Request $request)
    {
        $employee = $request->user()->employee;

        if (! $employee) {
            abort(response()->json([
                'success' => false,
                'message' => 'Akun Anda tidak terhubung dengan data pegawai.',
            ], 422));
        }

        return $employee;
    }

    protected function formatShift(?Shift $shift): ?array
    {
        if (! $shift) {
            return null;
        }

        return [
            'id' => $shift->id,
            'code' => $shift->code,
            'name' => $shift->name,
            'start_time' => $shift->start_time ? Carbon::parse($shift->start_time)->format('H:i') : null,
            'end_time' => $shift->end_time ? Carbon::parse($shift->end_time)->format('H:i') : null,
        ];
    }
}
