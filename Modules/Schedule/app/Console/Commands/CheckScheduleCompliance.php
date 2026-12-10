<?php

namespace Modules\Schedule\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Modules\Schedule\Contracts\Services\SpCandidateServiceInterface;
use Modules\Schedule\Models\Schedule;

class CheckScheduleCompliance extends Command
{
    protected $signature = 'schedule:check-compliance';

    protected $description = 'Cek kepatuhan kehadiran pegawai terhadap jadwal & shift, 30 menit setelah jam shift dimulai (SP Candidate checker)';

    public function handle(
        SpCandidateServiceInterface $spCandidateService
    ): int {
        $today = Carbon::today();
        $now = Carbon::now();
        $latestEligibleShiftStart = $now->copy()->subMinutes(30);

        $schedules = collect();
        if ($latestEligibleShiftStart->isSameDay($today)) {
            $schedules = Schedule::query()
                ->select(['id', 'employee_id', 'shift_id'])
                ->where('date', '>=', $today->toDateString())
                ->where('date', '<', $today->copy()->addDay()->toDateString())
                ->where('type', 'kerja')
                ->whereNotNull('shift_id')
                ->whereHas('employee', fn($query) => $query->where('is_active', true))
                ->whereHas('shift', fn($query) => $query->whereTime(
                    'start_time',
                    '<=',
                    $latestEligibleShiftStart->format('H:i:s')
                ))
                ->with('shift:id,start_time')
                ->get();
        }

        $checked = 0;

        foreach ($schedules as $schedule) {
            $shift = $schedule->shift;
            if (!$shift) {
                continue;
            }

            $shiftStart = Carbon::parse($today->format('Y-m-d') . ' ' . $shift->start_time->format('H:i:s'));
            $checkTime = $shiftStart->copy()->addMinutes(30);

            if ($now->lt($checkTime)) {
                continue;
            }

            $spCandidateService->runCheck($schedule->employee_id, $today, $shift->id);
            $checked++;
        }

        $this->info("Compliance check selesai. {$checked} pegawai diproses.");

        return self::SUCCESS;
    }
}
