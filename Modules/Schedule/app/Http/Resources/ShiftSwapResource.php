<?php

namespace Modules\Schedule\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Master\Models\Employee;
use Modules\Master\Models\Shift;
use Modules\Schedule\Contracts\Services\ShiftSwapServiceInterface;

class ShiftSwapResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $changes = app(ShiftSwapServiceInterface::class)->scheduleChanges($this->resource);

        return [
            'id' => $this->resource->id,
            'type' => $this->resource->type,
            'status' => $this->resource->status,
            'target_date' => $this->resource->target_date?->format('Y-m-d'),
            'replacement_date' => $this->resource->replacement_date?->format('Y-m-d'),
            'reason' => $this->resource->reason,
            'peer_rejection_reason' => $this->resource->peer_rejection_reason,
            'hrd_rejection_reason' => $this->resource->hrd_rejection_reason,
            'peer_responded_at' => $this->resource->peer_responded_at?->toISOString(),
            'processed_by_name' => $this->resource->processor?->name,
            'processed_at' => $this->resource->approved_at?->toISOString(),
            'created_at' => $this->resource->created_at?->toISOString(),
            'requester' => $this->employeeSummary($this->resource->requester),
            'peer' => $this->employeeSummary($this->resource->peer),
            'requester_changes' => $this->formatChanges($changes['requester']),
            'peer_changes' => $this->formatChanges($changes['peer']),
        ];
    }

    protected function employeeSummary(?Employee $employee): ?array
    {
        if (! $employee) {
            return null;
        }

        $department = $employee->currentDepartment();
        $position = $employee->currentPosition();

        return [
            'id' => $employee->id,
            'name' => $employee->user?->name,
            'position' => $position?->name,
            'level' => $position?->level,
            'department' => $department ? ['id' => $department->id, 'name' => $department->name] : null,
        ];
    }

    protected function formatChanges(array $changes): array
    {
        return [
            'target' => $this->formatChange($changes['target']),
            'replacement' => isset($changes['replacement']) ? $this->formatChange($changes['replacement']) : null,
        ];
    }

    protected function formatChange(array $change): array
    {
        return [
            'date' => $change['date'],
            'from' => ['type' => $change['from']['type'], 'shift' => $this->formatShift($change['from']['shift'])],
            'to' => ['type' => $change['to']['type'], 'shift' => $this->formatShift($change['to']['shift'])],
        ];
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
