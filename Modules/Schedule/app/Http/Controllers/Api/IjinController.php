<?php

namespace Modules\Schedule\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Modules\Schedule\Contracts\Services\IjinServiceInterface;
use Modules\Schedule\Exceptions\IjinException;
use Modules\Schedule\Http\Resources\IjinRequestResource;
use Modules\Schedule\Models\Schedule;
use Modules\Shared\Traits\ApiResponse;

class IjinController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected IjinServiceInterface $ijinService
    ) {}

    public function index(Request $request)
    {
        $employee = $this->resolveEmployee($request);

        $validator = validator($request->only(['month', 'status']), [
            'month' => ['nullable', 'date_format:Y-m'],
            'status' => ['nullable', 'in:pending,approved,rejected'],
        ], [
            'month.date_format' => 'Parameter month harus berformat YYYY-MM.',
            'status.in' => 'Parameter status harus salah satu dari: pending, approved, rejected.',
        ]);

        if ($validator->fails()) {
            return $this->error($validator->errors()->first(), 422, $validator->errors());
        }

        $requests = $this->ijinService->myRequests($employee->id)
            ->when($request->filled('status'), fn ($collection) => $collection->where('status', $request->input('status')))
            ->when($request->filled('month'), fn ($collection) => $collection->filter(
                fn ($item) => $item->target_date?->format('Y-m') === $request->input('month')
            ))
            ->values();

        return $this->success(
            IjinRequestResource::collection($requests),
            'Riwayat pengajuan ijin ditemukan.'
        );
    }

    public function show(Request $request, int $id)
    {
        $employee = $this->resolveEmployee($request);

        $ijinRequest = $this->ijinService->findForEmployee($employee->id, $id);

        if (! $ijinRequest) {
            return $this->error('Pengajuan ijin tidak ditemukan.', 404);
        }

        return $this->success(
            new IjinRequestResource($ijinRequest),
            'Detail pengajuan ijin ditemukan.'
        );
    }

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

        $options = $this->ijinService->optionsForEmployee($employee->id, $year, $month);

        return $this->success([
            'month' => $monthInput,
            'target_dates' => $options['work']->map(fn ($schedule) => [
                'schedule_id' => $schedule->id,
                'date' => $schedule->date->format('Y-m-d'),
                'shift' => $this->formatShift($schedule->shift),
            ])->values()->all(),
            'replacement_dates' => $options['libur']->map(fn ($schedule) => [
                'schedule_id' => $schedule->id,
                'date' => $schedule->date->format('Y-m-d'),
            ])->values()->all(),
        ], 'Opsi pengajuan ijin ditemukan.');
    }

    public function store(Request $request)
    {
        $employee = $this->resolveEmployee($request);

        $validator = validator($request->only(['target_date', 'replacement_date', 'reason']), [
            'target_date' => ['required', 'date_format:Y-m-d'],
            'replacement_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'target_date.required' => 'Tanggal tujuan wajib diisi.',
            'target_date.date_format' => 'Tanggal tujuan harus berformat YYYY-MM-DD.',
            'replacement_date.required' => 'Tanggal pengganti wajib diisi.',
            'replacement_date.date_format' => 'Tanggal pengganti harus berformat YYYY-MM-DD.',
            'reason.max' => 'Alasan maksimal 500 karakter.',
        ]);

        if ($validator->fails()) {
            return $this->error($validator->errors()->first(), 422, $validator->errors());
        }

        $validated = $validator->validated();

        $target = Schedule::query()
            ->where('employee_id', $employee->id)
            ->whereDate('date', $validated['target_date'])
            ->first();

        if (! $target) {
            return $this->error('Tanggal tujuan tidak ditemukan pada jadwal Anda.', 422);
        }

        $replacement = Schedule::query()
            ->where('employee_id', $employee->id)
            ->whereDate('date', $validated['replacement_date'])
            ->first();

        if (! $replacement) {
            return $this->error('Tanggal pengganti tidak ditemukan pada jadwal Anda.', 422);
        }

        try {
            $ijinRequest = $this->ijinService->submit(
                $employee->id,
                $target->id,
                $replacement->id,
                $validated['reason'] ?? null,
            );
        } catch (IjinException $exception) {
            return $this->error($exception->getMessage(), 422);
        }

        $ijinRequest->load(['targetSchedule.shift', 'replacementSchedule', 'replacementShift', 'approver']);

        return $this->success(
            new IjinRequestResource($ijinRequest),
            'Pengajuan ijin berhasil dikirim dan menunggu persetujuan HRD.',
            201
        );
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

    protected function formatShift($shift): ?array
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
