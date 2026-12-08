<?php

namespace Modules\Salary\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Modules\Salary\Contracts\Services\SalaryServiceInterface;
use Modules\Salary\Models\SalarySlip;
use Modules\Salary\Models\SalarySlipItem;

class SalaryController extends Controller
{
    public function __construct(
        protected SalaryServiceInterface $salaryService
    ) {}

    public function show(Request $request)
    {
        if (! $request->query->has('year') && ! $request->query->has('month')) {
            return $this->index($request);
        }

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
            return $this->error(implode(' ', array_unique($validator->errors()->all())), 422);
        }

        $employeeId = $this->authenticatedEmployeeId($request);
        if (! $employeeId) {
            return $this->error('Akun Anda tidak terhubung dengan data pegawai.', 403);
        }

        $year = (int) ($request->query('year') ?: now()->year);
        $month = (int) ($request->query('month') ?: now()->month);
        $period = sprintf('%04d-%02d', $year, $month);
        $slip = $this->salaryService->publishedForEmployee($employeeId, $period);

        if (! $slip) {
            return $this->error('Rincian gaji untuk periode tersebut belum tersedia.', 404);
        }

        return $this->salaryResponse($slip);
    }

    public function showById(Request $request, int $id)
    {
        $employeeId = $this->authenticatedEmployeeId($request);
        if (! $employeeId) {
            return $this->error('Akun Anda tidak terhubung dengan data pegawai.', 403);
        }

        $slip = $this->salaryService->publishedSlipByIdForEmployee($employeeId, $id);
        if (! $slip) {
            return $this->error('Rincian gaji tidak ditemukan.', 404);
        }

        return $this->salaryResponse($slip);
    }

    protected function index(Request $request)
    {
        $employeeId = $this->authenticatedEmployeeId($request);
        if (! $employeeId) {
            return $this->error('Akun Anda tidak terhubung dengan data pegawai.', 403);
        }

        $slips = $this->salaryService->publishedSlipsForEmployee($employeeId);

        return response()->json([
            'success' => true,
            'message' => 'Daftar slip gaji.',
            'data' => $slips->map(fn (SalarySlip $slip) => [
                'id' => $slip->id,
                'period' => $slip->period_month,
                'total' => $slip->total,
                'published_at' => $slip->published_at?->toIso8601String(),
            ])->all(),
        ]);
    }

    protected function salaryResponse(SalarySlip $slip)
    {
        return response()->json([
            'success' => true,
            'message' => 'Rincian gaji ditemukan.',
            'data' => $this->resource($slip),
        ]);
    }

    protected function authenticatedEmployeeId(Request $request): ?int
    {
        return $request->user()->employee?->id;
    }

    protected function resource(SalarySlip $slip): array
    {
        $allowances = $slip->items->where('item_type', 'allowance')->values();
        $overtime = $slip->items->where('item_type', 'overtime')->values();
        $deductions = $slip->items->where('item_type', 'deduction')->values();

        return [
            'id' => $slip->id,
            'period' => $slip->period_month,
            'status' => $slip->status,
            'base_salary' => (float) $slip->base_salary,
            'allowances' => $allowances->map(fn (SalarySlipItem $item) => [
                'type' => $item->name,
                'amount' => (float) $item->amount,
            ])->all(),
            'overtime_total' => (float) $slip->total_overtime,
            'overtime_claims' => $overtime->map(fn (SalarySlipItem $item) => [
                'date' => $item->source_date?->format('Y-m-d'),
                'approved_amount' => (float) $item->amount,
                'reason' => $item->note,
            ])->all(),
            'deductions' => $deductions->map(fn (SalarySlipItem $item) => [
                'type' => $item->name,
                'amount' => (float) $item->amount,
                'note' => $item->note,
            ])->all(),
            'adjustments' => $slip->adjustments->map(fn ($adjustment) => [
                'amount' => (float) $adjustment->amount,
                'note' => $adjustment->note,
            ])->values()->all(),
            'total' => $slip->total,
            'published_at' => $slip->published_at?->toIso8601String(),
        ];
    }

    protected function error(string $message, int $status)
    {
        return response()->json([
            'success' => false,
            'message' => $message,
        ], $status);
    }
}
