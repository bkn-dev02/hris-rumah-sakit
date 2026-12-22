<?php

namespace Modules\Schedule\Services;

use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\Attendance\Models\Attendance;
use Modules\Leave\Models\Holiday;
use Modules\Master\Models\Employee;
use Modules\Master\Models\Shift;
use Modules\Schedule\Contracts\Repositories\ScheduleRepositoryInterface;
use Modules\Schedule\Contracts\Repositories\ShiftSwapNotificationRepositoryInterface;
use Modules\Schedule\Contracts\Repositories\ShiftSwapRequestRepositoryInterface;
use Modules\Schedule\Contracts\Services\ScheduleServiceInterface;
use Modules\Schedule\Contracts\Services\ShiftSwapServiceInterface;
use Modules\Schedule\Exceptions\ShiftSwapException;
use Modules\Schedule\Models\HrdSwapReminder;
use Modules\Schedule\Models\Schedule;
use Modules\Schedule\Models\ShiftSwapRequest;
use Modules\Security\Models\ActivityLog;
use Modules\Security\Models\User;
use Modules\Security\Services\NotificationService;

class ShiftSwapService implements ShiftSwapServiceInterface
{
    public const MIN_REST_HOURS = 11;

    public function __construct(
        protected ShiftSwapRequestRepositoryInterface $swapRepository,
        protected ShiftSwapNotificationRepositoryInterface $notificationRepository,
        protected ScheduleRepositoryInterface $scheduleRepository,
        protected ScheduleServiceInterface $scheduleService,
        protected NotificationService $notifications,
    ) {}

    public function optionsForEmployee(int $employeeId, int $year, int $month): array
    {
        $start = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $schedules = $this->scheduleRepository->getForEmployeeAndDateRange(
            $employeeId,
            $start,
            $start->copy()->endOfMonth()
        );

        return [
            'work' => $schedules->filter(fn ($schedule) => $schedule->type === 'kerja' && $schedule->date->gt(Carbon::today()))->values(),
            'libur' => $schedules->filter(fn ($schedule) => $schedule->isLibur() && $schedule->date->gt(Carbon::today()))->values(),
        ];
    }

    public function candidatesForTarget(int $employeeId, Carbon $targetDate, string $type = 'cross_day'): Collection
    {
        $requester = Employee::query()->find($employeeId);
        $this->assertRequesterTargetWork($employeeId, $targetDate);

        $department = $requester?->currentDepartment();
        $level = $requester?->currentPosition()?->level;

        if (! $department || $level === null) {
            return new Collection;
        }

        if ($type === 'same_day') {
            $requesterTarget = $this->scheduleFor($employeeId, $targetDate);
            $eligibleIds = Schedule::query()
                ->whereDate('date', $targetDate->toDateString())
                ->where('type', 'kerja')
                ->where('shift_id', '!=', $requesterTarget?->shift_id)
                ->pluck('employee_id');
        } else {
            $eligibleIds = Schedule::query()
                ->whereDate('date', $targetDate->toDateString())
                ->where('type', 'libur')
                ->pluck('employee_id');
        }

        return Employee::query()
            ->with(['user', 'placements.position', 'placements.department'])
            ->where('employees.is_active', true)
            ->where('employees.id', '!=', $employeeId)
            ->whereIn('employees.id', $eligibleIds)
            ->whereHas('placements', fn ($query) => $query->active()->where('department_id', $department->id)
                ->whereHas('position', fn ($position) => $position->where('level', $level)))
            ->join('users', 'users.id', '=', 'employees.user_id')
            ->orderBy('users.name')
            ->select('employees.*')
            ->get();
    }

    public function replacementOptions(int $employeeId, int $peerEmployeeId, Carbon $targetDate): array
    {
        $this->assertRequesterTargetWork($employeeId, $targetDate);
        $peer = $this->assertPeerCandidate($employeeId, $peerEmployeeId);
        $this->assertPeerLiburOnTarget($peerEmployeeId, $targetDate);

        $monthStart = $targetDate->copy()->startOfMonth();
        $monthEnd = $targetDate->copy()->endOfMonth();

        $requesterLibur = $this->scheduleRepository->getForEmployeeAndDateRange($employeeId, $monthStart, $monthEnd)
            ->filter(fn ($schedule) => $schedule->isLibur() && $schedule->date->gt($targetDate));
        $peerWork = $this->scheduleRepository->getForEmployeeAndDateRange($peerEmployeeId, $monthStart, $monthEnd)
            ->filter(fn ($schedule) => $schedule->type === 'kerja' && $schedule->shift_id);
        $peerWorkByDate = $peerWork->keyBy(fn ($schedule) => $schedule->date->toDateString());

        $holidays = Holiday::query()
            ->whereBetween('date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->pluck('date')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->all();

        return $requesterLibur
            ->filter(fn ($schedule) => $peerWorkByDate->has($schedule->date->toDateString())
                && ! in_array($schedule->date->toDateString(), $holidays, true))
            ->sortBy(fn ($schedule) => $schedule->date)
            ->map(fn ($schedule) => [
                'date' => $schedule->date->copy(),
                'requester_schedule' => $schedule,
                'peer_schedule' => $peerWorkByDate->get($schedule->date->toDateString()),
                'peer_shift' => $peerWorkByDate->get($schedule->date->toDateString())?->shift,
            ])
            ->values()
            ->all();
    }

    public function submit(int $employeeId, int $peerEmployeeId, Carbon $targetDate, ?Carbon $replacementDate, ?string $reason, string $type = 'cross_day'): ShiftSwapRequest
    {
        return DB::transaction(function () use ($employeeId, $peerEmployeeId, $targetDate, $replacementDate, $reason, $type) {
            $requester = Employee::query()->find($employeeId);

            if (! $requester || ! $requester->is_active) {
                throw new ShiftSwapException('Akun pegawai tidak aktif.');
            }

            $this->assertPeerCandidate($employeeId, $peerEmployeeId);

            if ($type === 'same_day') {
                return $this->submitSameDay($employeeId, $peerEmployeeId, $targetDate, $reason);
            }

            if (! $replacementDate) {
                throw new ShiftSwapException('Tanggal pengganti wajib diisi untuk tukar shift lintas hari.');
            }

            $requesterTarget = $this->scheduleFor($employeeId, $targetDate);
            $requesterReplacement = $this->scheduleFor($employeeId, $replacementDate);
            $peerTarget = $this->scheduleFor($peerEmployeeId, $targetDate);
            $peerReplacement = $this->scheduleFor($peerEmployeeId, $replacementDate);

            if (! $requesterTarget || $requesterTarget->type !== 'kerja' || ! $requesterTarget->shift_id) {
                throw new ShiftSwapException('Hari tujuan harus jadwal kerja Anda.');
            }

            if (! $requesterReplacement || ! $requesterReplacement->isLibur()) {
                throw new ShiftSwapException('Hari pengganti harus jadwal libur Anda.');
            }

            $this->assertPeerLiburOnTarget($peerEmployeeId, $targetDate);
            $this->assertPeerWorkOnReplacement($peerEmployeeId, $replacementDate);

            $this->assertValidDatePair($targetDate, $replacementDate, false);
            $this->assertDatesUnlocked($employeeId, $peerEmployeeId, $targetDate, $replacementDate, null);
            $this->assertNoAttendanceOrReport($employeeId, $peerEmployeeId, $targetDate, $replacementDate);

            $swap = $this->swapRepository->create([
                'type' => 'cross_day',
                'requester_employee_id' => $employeeId,
                'peer_employee_id' => $peerEmployeeId,
                'requester_target_schedule_id' => $requesterTarget->id,
                'requester_replacement_schedule_id' => $requesterReplacement->id,
                'requester_target_shift_id' => $requesterTarget->shift_id,
                'peer_replacement_shift_id' => $peerReplacement->shift_id,
                'target_date' => $targetDate->toDateString(),
                'replacement_date' => $replacementDate->toDateString(),
                'status' => 'pending_peer',
                'reason' => $reason,
            ]);

            $peerUserId = Employee::query()->find($peerEmployeeId)?->user_id;
            if ($peerUserId) {
                $this->notificationRepository->createForUser($peerUserId, $swap->id, 'request_received');
            }

            $this->recordSwapActivity($swap, 'created', 'Pengajuan tukar shift dibuat', $requester->user_id, [
                'reason' => $reason,
            ]);

            return $swap;
        });
    }

    protected function submitSameDay(int $employeeId, int $peerEmployeeId, Carbon $targetDate, ?string $reason): ShiftSwapRequest
    {
        $requesterTarget = $this->scheduleFor($employeeId, $targetDate);
        $peerTarget = $this->scheduleFor($peerEmployeeId, $targetDate);

        if (! $requesterTarget || $requesterTarget->type !== 'kerja' || ! $requesterTarget->shift_id) {
            throw new ShiftSwapException('Hari tujuan harus jadwal kerja Anda.');
        }

        if (! $peerTarget || $peerTarget->type !== 'kerja' || ! $peerTarget->shift_id) {
            throw new ShiftSwapException('Rekan tidak terjadwal kerja pada hari tujuan.');
        }

        if ($peerTarget->shift_id === $requesterTarget->shift_id) {
            throw new ShiftSwapException('Rekan memiliki shift yang sama dengan Anda pada hari tujuan.');
        }

        if ($targetDate->lte(Carbon::today())) {
            throw new ShiftSwapException('Tanggal tujuan harus setelah hari ini.');
        }

        $this->assertDatesUnlocked($employeeId, $peerEmployeeId, $targetDate, null, null);
        $this->assertNoAttendanceOrReport($employeeId, $peerEmployeeId, $targetDate, null);

        $swap = $this->swapRepository->create([
            'type' => 'same_day',
            'requester_employee_id' => $employeeId,
            'peer_employee_id' => $peerEmployeeId,
            'requester_target_schedule_id' => $requesterTarget->id,
            'requester_replacement_schedule_id' => null,
            'requester_target_shift_id' => $requesterTarget->shift_id,
            'peer_replacement_shift_id' => $peerTarget->shift_id,
            'target_date' => $targetDate->toDateString(),
            'replacement_date' => null,
            'status' => 'pending_peer',
            'reason' => $reason,
        ]);

        $this->notifyEmployee($peerEmployeeId, $swap->id, 'request_received');

        $this->recordSwapActivity($swap, 'created', 'Pengajuan tukar shift dibuat', Employee::query()->find($employeeId)?->user_id, [
            'reason' => $reason,
        ]);

        return $swap;
    }

    public function peerAccept(int $requestId, int $peerEmployeeId): ShiftSwapRequest
    {
        return DB::transaction(function () use ($requestId, $peerEmployeeId) {
            $swap = $this->lockSwap($requestId);
            $this->assertPendingPeer($swap);
            $this->assertSchedulesUnchanged($swap, false);

            $updated = $this->swapRepository->update($swap, [
                'status' => 'pending_hrd',
                'peer_responded_at' => now(),
            ]);

            $this->recordSwapActivity($updated, 'updated', 'Rekan menyetujui tukar shift', Employee::query()->find($peerEmployeeId)?->user_id, [
                'status_from' => 'pending_peer',
                'status_to' => 'pending_hrd',
            ]);

            $this->notifyEmployee($swap->requester_employee_id, $swap->id, 'peer_accepted');

            return $updated;
        });
    }

    public function peerReject(int $requestId, int $peerEmployeeId, ?string $reason): ShiftSwapRequest
    {
        return DB::transaction(function () use ($requestId, $peerEmployeeId, $reason) {
            $swap = $this->lockSwap($requestId);
            $this->assertPendingPeer($swap);

            $updated = $this->swapRepository->update($swap, [
                'status' => 'rejected_peer',
                'peer_rejection_reason' => $reason,
                'peer_responded_at' => now(),
            ]);

            $this->recordSwapActivity($updated, 'updated', 'Rekan menolak tukar shift', Employee::query()->find($peerEmployeeId)?->user_id, [
                'status_from' => 'pending_peer',
                'status_to' => 'rejected_peer',
                'peer_rejection_reason' => $reason,
            ]);

            $this->notifyEmployee($swap->requester_employee_id, $swap->id, 'peer_rejected');

            return $updated;
        });
    }

    public function cancel(int $requestId, int $employeeId): ShiftSwapRequest
    {
        return DB::transaction(function () use ($requestId, $employeeId) {
            $swap = $this->lockSwap($requestId);

            if (! $swap->isPendingPeer()) {
                throw new ShiftSwapException('Pengajuan ini hanya dapat dibatalkan saat menunggu respons rekan.');
            }

            $updated = $this->swapRepository->update($swap, ['status' => 'cancelled']);

            $this->recordSwapActivity($updated, 'updated', 'Pengajuan tukar shift dibatalkan pemohon', Employee::query()->find($employeeId)?->user_id, [
                'status_from' => 'pending_peer',
                'status_to' => 'cancelled',
            ]);

            return $updated;
        });
    }

    public function hrdApprove(int $requestId, int $approverUserId): ShiftSwapRequest
    {
        return DB::transaction(function () use ($requestId, $approverUserId) {
            $swap = $this->lockSwap($requestId);

            if (! $swap->isPendingHrd()) {
                throw new ShiftSwapException('Pengajuan ini sudah diproses sebelumnya.');
            }

            $rows = $this->assertSchedulesUnchanged($swap, true);
            $approverEmployeeId = User::query()->find($approverUserId)?->employee?->id;

            if ($swap->type === 'same_day') {
                $this->scheduleService->assign(
                    employeeId: $swap->requester_employee_id,
                    date: $swap->target_date->copy(),
                    type: 'kerja',
                    shiftId: $rows['peerTarget']->shift_id,
                    createdByEmployeeId: $approverEmployeeId,
                    actorUserId: $approverUserId,
                );
                $this->scheduleService->assign(
                    employeeId: $swap->peer_employee_id,
                    date: $swap->target_date->copy(),
                    type: 'kerja',
                    shiftId: $rows['requesterTarget']->shift_id,
                    createdByEmployeeId: $approverEmployeeId,
                    actorUserId: $approverUserId,
                );
            } else {
                $this->scheduleService->assign(
                    employeeId: $swap->requester_employee_id,
                    date: $swap->target_date->copy(),
                    type: 'libur',
                    shiftId: null,
                    createdByEmployeeId: $approverEmployeeId,
                    actorUserId: $approverUserId,
                );
                $this->scheduleService->assign(
                    employeeId: $swap->requester_employee_id,
                    date: $swap->replacement_date->copy(),
                    type: 'kerja',
                    shiftId: $rows['peerReplacement']->shift_id,
                    createdByEmployeeId: $approverEmployeeId,
                    actorUserId: $approverUserId,
                );
                $this->scheduleService->assign(
                    employeeId: $swap->peer_employee_id,
                    date: $swap->target_date->copy(),
                    type: 'kerja',
                    shiftId: $rows['requesterTarget']->shift_id,
                    createdByEmployeeId: $approverEmployeeId,
                    actorUserId: $approverUserId,
                );
                $this->scheduleService->assign(
                    employeeId: $swap->peer_employee_id,
                    date: $swap->replacement_date->copy(),
                    type: 'libur',
                    shiftId: null,
                    createdByEmployeeId: $approverEmployeeId,
                    actorUserId: $approverUserId,
                );
            }

            $updated = $this->swapRepository->update($swap, [
                'status' => 'approved',
                'processed_by' => $approverUserId,
                'approved_at' => now(),
            ]);

            $this->recordSwapActivity($updated, 'updated', 'HRD menyetujui tukar shift', $approverUserId, [
                'status_from' => 'pending_hrd',
                'status_to' => 'approved',
            ]);

            $this->notifyEmployee($swap->requester_employee_id, $swap->id, 'hrd_approved');
            $this->notifyEmployee($swap->peer_employee_id, $swap->id, 'hrd_approved');

            return $updated;
        });
    }

    public function hrdReject(int $requestId, int $approverUserId, string $reason): ShiftSwapRequest
    {
        return DB::transaction(function () use ($requestId, $approverUserId, $reason) {
            $swap = $this->lockSwap($requestId);

            if (! $swap->isPendingHrd()) {
                throw new ShiftSwapException('Pengajuan ini sudah diproses sebelumnya.');
            }

            $updated = $this->swapRepository->update($swap, [
                'status' => 'rejected_hrd',
                'hrd_rejection_reason' => $reason,
                'processed_by' => $approverUserId,
                'approved_at' => now(),
            ]);

            $this->recordSwapActivity($updated, 'updated', 'HRD menolak tukar shift', $approverUserId, [
                'status_from' => 'pending_hrd',
                'status_to' => 'rejected_hrd',
                'hrd_rejection_reason' => $reason,
            ]);

            $this->notifyEmployee($swap->requester_employee_id, $swap->id, 'hrd_rejected');
            $this->notifyEmployee($swap->peer_employee_id, $swap->id, 'hrd_rejected');

            return $updated;
        });
    }

    public function expirePendingPeer(): int
    {
        return $this->swapRepository->expirePendingPeer();
    }

    public function paginateForManagement(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->swapRepository->paginate($perPage, $filters);
    }

    public function forRequester(int $employeeId): Collection
    {
        return $this->swapRepository->forRequester($employeeId);
    }

    public function forPeer(int $employeeId): Collection
    {
        return $this->swapRepository->forPeer($employeeId);
    }

    public function findForRelated(int $employeeId, int $requestId): ?ShiftSwapRequest
    {
        return $this->swapRepository->findForRelated($employeeId, $requestId);
    }

    public function pendingIncomingCount(int $employeeId): int
    {
        return $this->swapRepository->pendingIncomingCount($employeeId);
    }

    public function notificationsFor(int $userId): Collection
    {
        return $this->notificationRepository->forUser($userId);
    }

    public function unreadNotificationCount(int $userId): int
    {
        return $this->notificationRepository->unreadCount($userId);
    }

    public function markNotificationsRead(int $userId): void
    {
        $this->notificationRepository->markAllReadForUser($userId);
    }

    public function scheduleChanges(ShiftSwapRequest $request): array
    {
        $requesterShift = $request->requesterTargetShift;
        $peerShift = $request->peerReplacementShift;

        if (! $requesterShift && $request->requester_target_shift_id) {
            $requesterShift = Shift::query()->find($request->requester_target_shift_id);
        }
        if (! $peerShift && $request->peer_replacement_shift_id) {
            $peerShift = Shift::query()->find($request->peer_replacement_shift_id);
        }

        if ($request->type === 'same_day') {
            $peerShift = $peerShift
                ?? $this->scheduleFor($request->peer_employee_id, $request->target_date)?->shift
                ?? Shift::query()->find($request->peer_replacement_shift_id);

            return [
                'requester' => [
                    'target' => [
                        'date' => $request->target_date?->format('Y-m-d'),
                        'from' => ['type' => 'kerja', 'shift' => $requesterShift],
                        'to' => ['type' => 'kerja', 'shift' => $peerShift],
                    ],
                    'replacement' => null,
                ],
                'peer' => [
                    'target' => [
                        'date' => $request->target_date?->format('Y-m-d'),
                        'from' => ['type' => 'kerja', 'shift' => $peerShift],
                        'to' => ['type' => 'kerja', 'shift' => $requesterShift],
                    ],
                    'replacement' => null,
                ],
            ];
        }

        return [
            'requester' => [
                'target' => [
                    'date' => $request->target_date?->format('Y-m-d'),
                    'from' => ['type' => 'kerja', 'shift' => $requesterShift],
                    'to' => ['type' => 'libur', 'shift' => null],
                ],
                'replacement' => [
                    'date' => $request->replacement_date?->format('Y-m-d'),
                    'from' => ['type' => 'libur', 'shift' => null],
                    'to' => ['type' => 'kerja', 'shift' => $peerShift],
                ],
            ],
            'peer' => [
                'target' => [
                    'date' => $request->target_date?->format('Y-m-d'),
                    'from' => ['type' => 'libur', 'shift' => null],
                    'to' => ['type' => 'kerja', 'shift' => $requesterShift],
                ],
                'replacement' => [
                    'date' => $request->replacement_date?->format('Y-m-d'),
                    'from' => ['type' => 'kerja', 'shift' => $peerShift],
                    'to' => ['type' => 'libur', 'shift' => null],
                ],
            ],
        ];
    }

    public function pendingHrdSwapsForReminder(User $user): Collection
    {
        if (! $user->roles()->whereIn('code', ['hrd', 'admin', 'super-admin'])->exists()) {
            return new Collection;
        }

        $pending = ShiftSwapRequest::query()
            ->with(['requester.user', 'peer.user'])
            ->where('status', 'pending_hrd')
            ->orderBy('id')
            ->get();

        if ($pending->isEmpty()) {
            return $pending;
        }

        $reminder = HrdSwapReminder::query()->where('user_id', $user->id)->first();

        if (! $reminder) {
            return $pending;
        }

        if ($pending->max('id') > $reminder->last_seen_swap_id) {
            return $pending;
        }

        return $reminder->remind_after && $reminder->remind_after->lte(now()) ? $pending : new Collection;
    }

    public function snoozeHrdReminder(User $user): void
    {
        $maxPendingId = (int) ShiftSwapRequest::query()->where('status', 'pending_hrd')->max('id');

        HrdSwapReminder::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'remind_after' => now()->addHour(),
                'last_seen_swap_id' => $maxPendingId,
            ]
        );
    }

    protected function recordSwapActivity(ShiftSwapRequest $swap, string $event, string $description, ?int $causerUserId, array $extra = []): void
    {
        ActivityLog::create([
            'log_name' => 'shift_swap',
            'description' => $description,
            'event' => $event,
            'subject_type' => ShiftSwapRequest::class,
            'subject_id' => $swap->id,
            'causer_type' => $causerUserId ? User::class : null,
            'causer_id' => $causerUserId,
            'properties' => array_merge([
                'type' => $swap->type,
                'status' => $swap->status,
                'target_date' => $swap->target_date?->toDateString(),
                'replacement_date' => $swap->replacement_date?->toDateString(),
                'requester_employee_id' => $swap->requester_employee_id,
                'peer_employee_id' => $swap->peer_employee_id,
            ], $extra),
        ]);
    }

    public function restWarnings(ShiftSwapRequest $request): array
    {
        if ($request->type !== 'same_day') {
            return [];
        }

        $changes = $this->scheduleChanges($request);
        $pairs = [
            [$request->requester_employee_id, $changes['requester']['target']['to']['shift'] ?? null],
            [$request->peer_employee_id, $changes['peer']['target']['to']['shift'] ?? null],
        ];

        $warnings = [];

        foreach ($pairs as [$employeeId, $newShift]) {
            if (! $newShift) {
                continue;
            }

            $employee = Employee::query()->with('user')->find($employeeId);
            $name = $employee?->user?->name ?? ('Pegawai #'.$employeeId);
            [$newStart, $newEnd] = $this->shiftInterval($newShift, $request->target_date);

            $previous = $this->scheduleFor($employeeId, $request->target_date->copy()->subDay());
            if ($previous && $previous->type === 'kerja' && $previous->shift) {
                [, $previousEnd] = $this->shiftInterval($previous->shift, $previous->date);
                $gap = ($newStart->timestamp - $previousEnd->timestamp) / 3600;
                if ($gap < self::MIN_REST_HOURS) {
                    $warnings[] = $this->restWarning($employeeId, $name, 'previous', (float) $gap, $newShift, $request);
                }
            }

            $next = $this->scheduleFor($employeeId, $request->target_date->copy()->addDay());
            if ($next && $next->type === 'kerja' && $next->shift) {
                [$nextStart] = $this->shiftInterval($next->shift, $next->date);
                $gap = ($nextStart->timestamp - $newEnd->timestamp) / 3600;
                if ($gap < self::MIN_REST_HOURS) {
                    $warnings[] = $this->restWarning($employeeId, $name, 'next', (float) $gap, $newShift, $request);
                }
            }
        }

        return $warnings;
    }

    protected function restWarning(int $employeeId, string $name, string $side, float $gap, Shift $newShift, ShiftSwapRequest $request): array
    {
        $gapText = rtrim(rtrim(number_format($gap, 1, '.', ''), '0'), '.');
        $when = $side === 'previous' ? 'sebelum' : 'sesudah';

        return [
            'employee_id' => $employeeId,
            'employee_name' => $name,
            'side' => $side,
            'gap_hours' => $gap,
            'min_rest_hours' => self::MIN_REST_HOURS,
            'target_date' => $request->target_date->format('Y-m-d'),
            'new_shift' => [
                'id' => $newShift->id,
                'code' => $newShift->code,
                'name' => $newShift->name,
            ],
            'message' => 'Jeda istirahat '.$name.' hanya '.$gapText.' jam '.$when.' shift baru ('.$newShift->name.') pada '.$request->target_date->format('Y-m-d').'.',
        ];
    }

    protected function shiftInterval(Shift $shift, Carbon $date): array
    {
        $startTime = Carbon::parse((string) $shift->start_time);
        $endTime = Carbon::parse((string) $shift->end_time);

        $start = $date->copy()->setTime($startTime->hour, $startTime->minute, $startTime->second);
        $end = $date->copy()->setTime($endTime->hour, $endTime->minute, $endTime->second);

        if ($end->lte($start)) {
            $end->addDay();
        }

        return [$start, $end];
    }

    public function departmentComparison(ShiftSwapRequest $request): array
    {
        $department = $request->requester?->currentDepartment() ?? $request->peer?->currentDepartment();
        $departmentId = $department?->id;

        $employeeIds = $departmentId
            ? Employee::query()->whereHas('placements', fn ($q) => $q->active()->where('department_id', $departmentId))->pluck('id')->all()
            : [$request->requester_employee_id, $request->peer_employee_id];

        $employees = Employee::query()->with('user')->whereIn('id', $employeeIds)->get()
            ->mapWithKeys(fn ($employee) => [$employee->id => $employee->user?->name ?? ('Pegawai #'.$employee->id)]);

        $dates = [$request->target_date->copy(), $request->replacement_date?->copy()];
        $dates = array_values(array_filter($dates));

        $schedules = Schedule::query()
            ->whereIn('employee_id', $employeeIds)
            ->where(function ($query) use ($dates) {
                foreach ($dates as $date) {
                    $query->orWhereDate('date', $date->toDateString());
                }
            })
            ->with('shift')
            ->get();

        $buildState = function (bool $applySwap) use ($schedules, $request): array {
            $state = [];
            foreach ($schedules as $schedule) {
                $state[$schedule->employee_id][$schedule->date->toDateString()] = [
                    'type' => $schedule->type,
                    'shift_id' => $schedule->shift_id,
                ];
            }

            if ($applySwap) {
                $targetKey = $request->target_date->toDateString();

                if ($request->type === 'same_day') {
                    if ($request->status === 'approved') {
                        $state[$request->requester_employee_id][$targetKey] = ['type' => 'kerja', 'shift_id' => $request->requester_target_shift_id];
                        $state[$request->peer_employee_id][$targetKey] = ['type' => 'kerja', 'shift_id' => $request->peer_replacement_shift_id];
                    } else {
                        $requesterShiftNow = $state[$request->requester_employee_id][$targetKey]['shift_id'] ?? $request->requester_target_shift_id;
                        $peerShiftNow = $state[$request->peer_employee_id][$targetKey]['shift_id'] ?? $request->peer_replacement_shift_id;
                        $state[$request->requester_employee_id][$targetKey] = ['type' => 'kerja', 'shift_id' => $peerShiftNow];
                        $state[$request->peer_employee_id][$targetKey] = ['type' => 'kerja', 'shift_id' => $requesterShiftNow];
                    }

                    return $state;
                }

                $replacementKey = $request->replacement_date?->toDateString();
                $requesterTargetShift = $state[$request->requester_employee_id][$targetKey]['shift_id'] ?? $request->requester_target_shift_id;
                $peerReplacementShift = $replacementKey ? ($state[$request->peer_employee_id][$replacementKey]['shift_id'] ?? $request->peer_replacement_shift_id) : null;

                if ($request->status === 'approved') {
                    $state[$request->requester_employee_id][$targetKey] = ['type' => 'kerja', 'shift_id' => $request->requester_target_shift_id];
                    $state[$request->peer_employee_id][$targetKey] = ['type' => 'libur', 'shift_id' => null];
                    if ($replacementKey) {
                        $state[$request->requester_employee_id][$replacementKey] = ['type' => 'libur', 'shift_id' => null];
                        $state[$request->peer_employee_id][$replacementKey] = ['type' => 'kerja', 'shift_id' => $request->peer_replacement_shift_id];
                    }
                } else {
                    $state[$request->requester_employee_id][$targetKey] = ['type' => 'libur', 'shift_id' => null];
                    $state[$request->peer_employee_id][$targetKey] = ['type' => 'kerja', 'shift_id' => $requesterTargetShift];
                    if ($replacementKey) {
                        $state[$request->requester_employee_id][$replacementKey] = ['type' => 'kerja', 'shift_id' => $peerReplacementShift];
                        $state[$request->peer_employee_id][$replacementKey] = ['type' => 'libur', 'shift_id' => null];
                    }
                }
            }

            return $state;
        };

        $shiftById = Shift::query()->whereIn('id', $schedules->pluck('shift_id')->filter()->unique()->all())
            ->get()->keyBy('id');

        $group = function (array $state, Carbon $date) use ($employeeIds, $employees, $shiftById): array {
            $dateKey = $date->toDateString();
            $byShift = [];
            $libur = [];

            foreach ($employeeIds as $employeeId) {
                $cell = $state[$employeeId][$dateKey] ?? null;
                if (! $cell) {
                    continue;
                }
                $name = $employees->get($employeeId, 'Pegawai #'.$employeeId);
                if ($cell['type'] === 'kerja' && $cell['shift_id']) {
                    $byShift[$cell['shift_id']][] = $name;
                } elseif ($cell['type'] === 'kerja') {
                    $byShift['none'][] = $name;
                } else {
                    $libur[] = $name;
                }
            }

            $shifts = collect($byShift)->map(function (array $names, $shiftId) use ($shiftById) {
                $shift = $shiftId === 'none' ? null : $shiftById->get($shiftId);
                sort($names);

                return [
                    'shift_id' => $shiftId === 'none' ? null : (int) $shiftId,
                    'code' => $shift?->code,
                    'name' => $shift?->name,
                    'start_time' => $shift?->start_time ? Carbon::parse($shift->start_time)->format('H:i') : null,
                    'end_time' => $shift?->end_time ? Carbon::parse($shift->end_time)->format('H:i') : null,
                    'count' => count($names),
                    'names' => $names,
                ];
            })->values()->sortBy(fn ($row) => [$row['start_time'] ?? '99:99', $row['name'] ?? ''])->values()->all();

            sort($libur);

            return [
                'shifts' => $shifts,
                'libur_count' => count($libur),
                'libur_names' => $libur,
            ];
        };

        $isApproved = $request->status === 'approved';
        $beforeState = $buildState($isApproved);
        $afterState = $buildState(! $isApproved);

        return [
            'department_id' => $departmentId,
            'department_name' => $department?->name,
            'dates' => collect($dates)->map(fn (Carbon $date) => [
                'date' => $date->format('Y-m-d'),
                'before' => $group($beforeState, $date),
                'after' => $group($afterState, $date),
            ])->values()->all(),
        ];
    }

    protected function lockSwap(int $requestId): ShiftSwapRequest
    {
        $swap = ShiftSwapRequest::query()->whereKey($requestId)->lockForUpdate()->first();

        if (! $swap) {
            throw new ModelNotFoundException('Pengajuan tukar shift tidak ditemukan.');
        }

        return $swap;
    }

    protected function assertPendingPeer(ShiftSwapRequest $swap): void
    {
        if (! $swap->isPendingPeer()) {
            throw new ShiftSwapException('Pengajuan ini sudah direspons sebelumnya.');
        }
    }

    protected function assertSchedulesUnchanged(ShiftSwapRequest $swap, bool $forApproval): array
    {
        if ($swap->type === 'same_day') {
            $requesterTarget = $this->scheduleForLocked($swap->requester_employee_id, $swap->target_date);
            $peerTarget = $this->scheduleForLocked($swap->peer_employee_id, $swap->target_date);

            $unchanged = $requesterTarget && $requesterTarget->type === 'kerja' && $requesterTarget->shift_id
                && $peerTarget && $peerTarget->type === 'kerja' && $peerTarget->shift_id
                && $peerTarget->shift_id !== $requesterTarget->shift_id;

            if (! $unchanged) {
                throw new ShiftSwapException('Jadwal salah satu pegawai sudah berubah sejak pengajuan dibuat.');
            }

            if ($swap->target_date->lte(Carbon::today())) {
                throw new ShiftSwapException($forApproval
                    ? 'Hari tujuan harus setelah tanggal persetujuan.'
                    : 'Pengajuan ini sudah kedaluwarsa.');
            }

            $this->assertDatesUnlocked($swap->requester_employee_id, $swap->peer_employee_id, $swap->target_date, null, $swap->id);
            $this->assertNoAttendanceOrReport($swap->requester_employee_id, $swap->peer_employee_id, $swap->target_date, null);

            return [
                'requesterTarget' => $requesterTarget,
                'requesterReplacement' => null,
                'peerTarget' => $peerTarget,
                'peerReplacement' => null,
            ];
        }

        $requesterTarget = $this->scheduleForLocked($swap->requester_employee_id, $swap->target_date);
        $requesterReplacement = $swap->replacement_date ? $this->scheduleForLocked($swap->requester_employee_id, $swap->replacement_date) : null;
        $peerTarget = $this->scheduleForLocked($swap->peer_employee_id, $swap->target_date);
        $peerReplacement = $swap->replacement_date ? $this->scheduleForLocked($swap->peer_employee_id, $swap->replacement_date) : null;

        $unchanged = $requesterTarget && $requesterTarget->type === 'kerja' && $requesterTarget->shift_id
            && $requesterReplacement && $requesterReplacement->isLibur()
            && $peerTarget && $peerTarget->isLibur()
            && $peerReplacement && $peerReplacement->type === 'kerja' && $peerReplacement->shift_id;

        if (! $unchanged) {
            throw new ShiftSwapException('Jadwal salah satu pegawai sudah berubah sejak pengajuan dibuat.');
        }

        if ($forApproval) {
            $today = Carbon::today();
            if ($swap->target_date->lte($today) || ($swap->replacement_date && $swap->replacement_date->lte($today))) {
                throw new ShiftSwapException('Hari tujuan dan hari pengganti harus setelah tanggal persetujuan.');
            }
        } else {
            $today = Carbon::today();
            if ($swap->target_date->lte($today) || ($swap->replacement_date && $swap->replacement_date->lte($today))) {
                throw new ShiftSwapException('Pengajuan ini sudah kedaluwarsa.');
            }
        }

        if ($swap->replacement_date && $swap->replacement_date->lte($swap->target_date)) {
            throw new ShiftSwapException('Hari pengganti harus setelah hari tujuan.');
        }

        if ($swap->replacement_date && Holiday::query()->whereDate('date', $swap->replacement_date->toDateString())->exists()) {
            throw new ShiftSwapException('Hari pengganti tidak boleh hari libur nasional.');
        }

        $this->assertDatesUnlocked($swap->requester_employee_id, $swap->peer_employee_id, $swap->target_date, $swap->replacement_date, $swap->id);
        $this->assertNoAttendanceOrReport($swap->requester_employee_id, $swap->peer_employee_id, $swap->target_date, $swap->replacement_date);

        return [
            'requesterTarget' => $requesterTarget,
            'requesterReplacement' => $requesterReplacement,
            'peerTarget' => $peerTarget,
            'peerReplacement' => $peerReplacement,
        ];
    }

    protected function assertRequesterTargetWork(int $employeeId, Carbon $targetDate): void
    {
        $target = $this->scheduleFor($employeeId, $targetDate);

        if (! $target || $target->type !== 'kerja' || ! $target->shift_id) {
            throw new ShiftSwapException('Hari tujuan harus jadwal kerja Anda.');
        }

        if ($targetDate->lte(Carbon::today())) {
            throw new ShiftSwapException('Tanggal tujuan harus setelah hari ini.');
        }
    }

    protected function assertPeerCandidate(int $employeeId, int $peerEmployeeId): Employee
    {
        if ($peerEmployeeId === $employeeId) {
            throw new ShiftSwapException('Anda tidak dapat menukar shift dengan diri sendiri.');
        }

        $requester = Employee::query()->find($employeeId);
        $peer = Employee::query()->find($peerEmployeeId);

        if (! $peer) {
            throw new ShiftSwapException('Rekan tukar shift tidak ditemukan.');
        }

        if (! $peer->is_active) {
            throw new ShiftSwapException('Rekan tukar shift tidak aktif.');
        }

        $requesterDepartmentId = $requester?->currentDepartment()?->id;
        $peerDepartmentId = $peer->currentDepartment()?->id;

        if (! $requesterDepartmentId || $requesterDepartmentId !== $peerDepartmentId) {
            throw new ShiftSwapException('Rekan harus berada di departemen yang sama dengan Anda.');
        }

        $requesterLevel = $requester?->currentPosition()?->level;
        $peerLevel = $peer->currentPosition()?->level;

        if ($requesterLevel === null || $peerLevel === null || $requesterLevel !== $peerLevel) {
            throw new ShiftSwapException('Rekan harus memiliki level posisi yang sama dengan Anda.');
        }

        return $peer;
    }

    protected function assertPeerLiburOnTarget(int $peerEmployeeId, Carbon $targetDate): void
    {
        $peerTarget = $this->scheduleFor($peerEmployeeId, $targetDate);

        if (! $peerTarget || ! $peerTarget->isLibur()) {
            throw new ShiftSwapException('Rekan tidak libur pada hari tujuan.');
        }
    }

    protected function assertPeerWorkOnReplacement(int $peerEmployeeId, Carbon $replacementDate): void
    {
        $peerReplacement = $this->scheduleFor($peerEmployeeId, $replacementDate);

        if (! $peerReplacement || $peerReplacement->type !== 'kerja' || ! $peerReplacement->shift_id) {
            throw new ShiftSwapException('Rekan tidak terjadwal kerja pada hari pengganti.');
        }
    }

    protected function assertValidDatePair(Carbon $targetDate, ?Carbon $replacementDate, bool $forApproval): void
    {
        if (! $replacementDate) {
            return;
        }

        if ($targetDate->format('Y-m') !== $replacementDate->format('Y-m')) {
            throw new ShiftSwapException('Hari tujuan dan hari pengganti harus dalam bulan yang sama.');
        }

        $today = Carbon::today();
        if ($targetDate->lte($today) || $replacementDate->lte($today)) {
            throw new ShiftSwapException($forApproval
                ? 'Hari tujuan dan hari pengganti harus setelah tanggal persetujuan.'
                : 'Hari tujuan dan hari pengganti harus setelah hari ini.');
        }

        if ($replacementDate->lte($targetDate)) {
            throw new ShiftSwapException('Hari pengganti harus setelah hari tujuan.');
        }

        if (Holiday::query()->whereDate('date', $replacementDate->toDateString())->exists()) {
            throw new ShiftSwapException('Hari pengganti tidak boleh hari libur nasional.');
        }
    }

    protected function assertDatesUnlocked(int $requesterId, int $peerId, Carbon $targetDate, ?Carbon $replacementDate, ?int $exceptRequestId): void
    {
        $pairs = [
            [$requesterId, $targetDate],
            [$peerId, $targetDate],
        ];

        if ($replacementDate) {
            $pairs[] = [$requesterId, $replacementDate];
            $pairs[] = [$peerId, $replacementDate];
        }

        foreach ($pairs as [$employeeId, $date]) {
            if ($this->swapRepository->dateLockedForEmployee($employeeId, $date, $exceptRequestId)) {
                throw new ShiftSwapException('Tanggal tersebut sedang terkunci oleh pengajuan lain yang masih aktif.');
            }
        }
    }

    protected function assertNoAttendanceOrReport(int $requesterId, int $peerId, Carbon $targetDate, ?Carbon $replacementDate): void
    {
        $dates = array_filter([$targetDate, $replacementDate]);

        foreach ([$requesterId, $peerId] as $employeeId) {
            foreach ($dates as $date) {
                $hasAttendance = Attendance::query()
                    ->where('employee_id', $employeeId)
                    ->whereDate('work_date', $date->toDateString())
                    ->exists();
                $schedule = $this->scheduleFor($employeeId, $date);
                $hasReport = $schedule ? $schedule->dailyReport()->exists() : false;

                if ($hasAttendance || $hasReport) {
                    throw new ShiftSwapException('Tanggal tersebut sudah memiliki presensi atau laporan harian.');
                }
            }
        }
    }

    protected function scheduleFor(int $employeeId, Carbon $date): ?Schedule
    {
        return Schedule::query()
            ->where('employee_id', $employeeId)
            ->whereDate('date', $date->toDateString())
            ->with('shift')
            ->first();
    }

    protected function scheduleForLocked(int $employeeId, Carbon $date): ?Schedule
    {
        return Schedule::query()
            ->where('employee_id', $employeeId)
            ->whereDate('date', $date->toDateString())
            ->lockForUpdate()
            ->with('shift')
            ->first();
    }

    protected function notifyEmployee(int $employeeId, int $swapId, string $type): void
    {
        $userId = Employee::query()->find($employeeId)?->user_id;

        if (! $userId) {
            return;
        }

        $this->notificationRepository->createForUser($userId, $swapId, $type);

        // Unified notification for Android. Rejections are intentionally not sent (product decision).
        if (in_array($type, ['peer_rejected', 'hrd_rejected'], true)) {
            return;
        }

        [$title, $message, $unifiedType] = match ($type) {
            'request_received' => ['Permintaan Tukar Shift', 'Ada rekan yang meminta tukar shift dengan Anda.', 'shift_swap_requested'],
            'peer_accepted' => ['Tukar Shift Diterima Rekan', 'Permintaan tukar shift Anda disetujui rekan dan menunggu persetujuan HRD.', 'shift_swap_peer_accepted'],
            'hrd_approved' => ['Tukar Shift Disetujui', 'Permintaan tukar shift telah disetujui HRD.', 'shift_swap_approved'],
            default => [null, null, null],
        };

        if (! $unifiedType) {
            return;
        }

        $this->notifications->notifyAfterCommit(
            userId: $userId,
            type: $unifiedType,
            title: $title,
            message: $message,
            referenceType: 'shift_swap_request',
            referenceId: $swapId,
            data: [
                'shift_swap_request_id' => $swapId,
                'status_event' => $type,
            ],
            dedupeKey: $unifiedType . ':' . $swapId . ':' . $userId
        );
    }
}
