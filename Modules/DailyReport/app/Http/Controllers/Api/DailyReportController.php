<?php

namespace Modules\DailyReport\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Modules\DailyReport\Contracts\Services\DailyReportServiceInterface;
use Modules\DailyReport\Http\Requests\Api\StoreDailyReportRequest;
use Modules\DailyReport\Http\Resources\DailyReportResource;
use Modules\Shared\Traits\ApiResponse;
use RuntimeException;

class DailyReportController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected DailyReportServiceInterface $dailyReportService
    ) {}

    public function index(Request $request)
    {
        $employee = $this->resolveEmployee($request);

        $validator = validator($request->only(['year', 'month']), [
            'year' => ['nullable', 'integer'],
            'month' => ['nullable', 'integer', 'between:1,12'],
        ], [
            'year.integer' => 'Parameter year harus berupa angka.',
            'month.integer' => 'Parameter month harus berupa angka.',
            'month.between' => 'Parameter month harus antara 1 sampai 12.',
        ]);

        if ($validator->fails()) {
            return $this->error($validator->errors()->first(), 422, $validator->errors());
        }

        $year = $request->integer('year') ?: now()->year;
        $month = $request->integer('month') ?: now()->month;

        $reports = $this->dailyReportService->listForMonth($employee->id, $year, $month);

        return $this->success(
            DailyReportResource::collection($reports),
            'Daftar laporan harian ditemukan.'
        );
    }

    public function store(StoreDailyReportRequest $request)
    {
        $employee = $this->resolveEmployee($request);

        $photoFiles = $request->file('photos', []);

        try {
            $report = $this->dailyReportService->createForEmployee(
                $employee->id,
                $request->validated(),
                is_array($photoFiles) ? array_values($photoFiles) : [$photoFiles]
            );
        } catch (RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(
            new DailyReportResource($report),
            'Laporan harian berhasil dibuat.',
            201
        );
    }

    public function show(Request $request, int $id)
    {
        $employee = $this->resolveEmployee($request);

        try {
            $report = $this->dailyReportService->findForEmployee($employee->id, $id);
        } catch (ModelNotFoundException $e) {
            return $this->error($e->getMessage(), 404);
        }

        return $this->success(
            new DailyReportResource($report),
            'Detail laporan harian ditemukan.'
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
}
