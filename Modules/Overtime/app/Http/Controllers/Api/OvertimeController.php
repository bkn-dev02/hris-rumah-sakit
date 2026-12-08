<?php

namespace Modules\Overtime\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Modules\Overtime\Contracts\Services\OvertimeServiceInterface;
use Modules\Overtime\Exceptions\OvertimeActionException;
use Modules\Overtime\Models\OvertimeRequest;

class OvertimeController extends Controller
{
    public function __construct(
        protected OvertimeServiceInterface $overtimeService
    ) {}

    public function index(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'year' => ['sometimes', 'integer', 'between:1,9999'],
            'month' => ['sometimes', 'integer', 'between:1,12'],
        ], [
            'year.integer' => 'Tahun harus berupa angka.',
            'year.between' => 'Tahun tidak valid.',
            'month.integer' => 'Bulan harus berupa angka.',
            'month.between' => 'Bulan harus antara 1 sampai 12.',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $employeeId = $request->user()->employee?->id;

        if (! $employeeId) {
            return $this->error('Akun Anda tidak terhubung dengan data pegawai.', 403);
        }

        $year = (int) ($request->query('year') ?: now()->year);
        $month = (int) ($request->query('month') ?: now()->month);
        $periodMonth = sprintf('%04d-%02d', $year, $month);
        $requests = $this->overtimeService->listForEmployeeInMonth($employeeId, $periodMonth);

        return response()->json([
            'success' => true,
            'message' => 'Daftar pengajuan lembur ditemukan.',
            'data' => $requests->map(fn (OvertimeRequest $overtime) => $this->resource($overtime))->values(),
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'employee_id' => ['prohibited'],
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'reason' => ['required', 'string'],
            'attachments' => ['required', 'array', 'min:1', 'max:5'],
            'attachments.*' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
        ], [
            'employee_id.prohibited' => 'ID pegawai tidak boleh dikirim dari aplikasi.',
            'date.required' => 'Tanggal lembur wajib diisi.',
            'date.date_format' => 'Tanggal harus menggunakan format YYYY-MM-DD.',
            'start_time.required' => 'Jam mulai wajib diisi.',
            'start_time.date_format' => 'Jam mulai harus menggunakan format HH:mm.',
            'end_time.required' => 'Jam selesai wajib diisi.',
            'end_time.date_format' => 'Jam selesai harus menggunakan format HH:mm.',
            'reason.required' => 'Alasan lembur wajib diisi.',
            'attachments.required' => 'Minimal satu foto bukti wajib dilampirkan.',
            'attachments.array' => 'Bukti lembur harus berupa daftar foto.',
            'attachments.min' => 'Minimal satu foto bukti wajib dilampirkan.',
            'attachments.max' => 'Maksimal lima foto bukti dapat dilampirkan.',
            'attachments.*.file' => 'Bukti lembur harus berupa file.',
            'attachments.*.mimes' => 'Bukti lembur hanya boleh berupa foto JPG, JPEG, atau PNG.',
            'attachments.*.max' => 'Ukuran setiap foto bukti maksimal 5 MB.',
        ]);

        $validator->after(function ($validator) use ($request) {
            $start = $request->input('start_time');
            $end = $request->input('end_time');

            if (is_string($start) && is_string($end) && preg_match('/^\d{2}:\d{2}$/', $start) && preg_match('/^\d{2}:\d{2}$/', $end) && $end <= $start) {
                $validator->errors()->add('end_time', 'Jam selesai harus setelah jam mulai.');
            }
        });

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $employeeId = $request->user()->employee?->id;

        if (! $employeeId) {
            return $this->error('Akun Anda tidak terhubung dengan data pegawai.', 403);
        }

        try {
            $overtime = $this->overtimeService->submitForEmployee(
                $employeeId,
                $validator->validated(),
                array_values($request->file('attachments', []))
            );
        } catch (OvertimeActionException $exception) {
            return $this->error($exception->getMessage(), 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan lembur berhasil dikirim.',
            'data' => $this->resource($overtime),
        ], 201);
    }

    public function show(Request $request, int $id)
    {
        $employeeId = $request->user()->employee?->id;

        if (! $employeeId) {
            return $this->error('Akun Anda tidak terhubung dengan data pegawai.', 403);
        }

        $overtime = $this->overtimeService->findForEmployee($employeeId, $id);

        if (! $overtime) {
            return $this->error('Pengajuan lembur tidak ditemukan.', 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail pengajuan lembur ditemukan.',
            'data' => $this->resource($overtime),
        ]);
    }

    protected function resource(OvertimeRequest $overtime): array
    {
        return [
            'id' => $overtime->id,
            'date' => $overtime->overtime_date->format('Y-m-d'),
            'start_time' => substr($overtime->start_time, 0, 5),
            'end_time' => substr($overtime->end_time, 0, 5),
            'duration_minutes' => $overtime->duration_minutes,
            'reason' => $overtime->reason,
            'status' => $overtime->status,
            'approved_amount' => $overtime->approved_amount,
            'reject_note' => $overtime->reject_note,
            'expires_at' => $overtime->expires_at?->toIso8601String(),
            'attachments' => $overtime->attachments->map(fn ($attachment) => [
                'id' => $attachment->id,
                'url' => URL::to(Storage::disk('public')->url($attachment->file_path)),
            ])->values(),
        ];
    }

    protected function validationError($validator)
    {
        return $this->error(implode(' ', array_unique($validator->errors()->all())), 422);
    }

    protected function error(string $message, int $status)
    {
        return response()->json([
            'success' => false,
            'message' => $message,
        ], $status);
    }
}
