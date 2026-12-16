<?php

namespace Modules\Schedule\Http\Controllers\Web;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Master\Models\Department;
use Modules\Schedule\Contracts\Services\ShiftSwapServiceInterface;
use Modules\Schedule\Exceptions\ShiftSwapException;
use Modules\Schedule\Models\ShiftSwapRequest;

class ShiftSwapController extends Controller
{
    public function __construct(
        protected ShiftSwapServiceInterface $shiftSwapService,
    ) {}

    public function index(Request $request)
    {
        $this->guardManagement($request);

        $filters = $request->validate([
            'status' => ['nullable', 'in:pending_peer,pending_hrd,approved,rejected_peer,rejected_hrd,cancelled,expired'],
            'month' => ['nullable', 'date_format:Y-m'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
        ]);

        $requests = $this->shiftSwapService->paginateForManagement(array_filter($filters));
        $departments = Department::query()->orderBy('name')->get();
        $comparisons = $requests->getCollection()->mapWithKeys(fn (ShiftSwapRequest $swap) => [
            $swap->id => $this->shiftSwapService->departmentComparison($swap),
        ])->all();
        $changes = $requests->getCollection()->mapWithKeys(fn (ShiftSwapRequest $swap) => [
            $swap->id => $this->shiftSwapService->scheduleChanges($swap),
        ])->all();
        $restWarnings = $requests->getCollection()->mapWithKeys(fn (ShiftSwapRequest $swap) => [
            $swap->id => $this->shiftSwapService->restWarnings($swap),
        ])->all();

        return view('schedule::tukar-shift.index', compact('requests', 'departments', 'filters', 'comparisons', 'changes', 'restWarnings'));
    }

    public function snoozeReminder(Request $request)
    {
        $this->guardManagement($request);

        $this->shiftSwapService->snoozeHrdReminder($request->user());

        return response()->json([
            'success' => true,
            'message' => 'Pengingat tukar shift ditunda 1 jam.',
        ]);
    }

    public function approve(Request $request, ShiftSwapRequest $shiftSwapRequest)
    {
        $this->guardManagement($request);

        try {
            $this->shiftSwapService->hrdApprove($shiftSwapRequest->id, $request->user()->id);
        } catch (ShiftSwapException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('schedule.tukar-shift.index')
            ->with('success', 'Tukar shift disetujui. Jadwal kedua pegawai sudah diperbarui.');
    }

    public function reject(Request $request, ShiftSwapRequest $shiftSwapRequest)
    {
        $this->guardManagement($request);

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->shiftSwapService->hrdReject($shiftSwapRequest->id, $request->user()->id, $validated['rejection_reason']);
        } catch (ShiftSwapException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('schedule.tukar-shift.index')
            ->with('success', 'Pengajuan tukar shift ditolak.');
    }

    protected function guardManagement(Request $request): void
    {
        abort_unless(
            $request->user()->roles()->whereIn('code', ['hrd', 'admin', 'super-admin'])->exists(),
            403,
            'Hanya HRD dan Admin yang dapat mengakses halaman ini.'
        );
    }
}
