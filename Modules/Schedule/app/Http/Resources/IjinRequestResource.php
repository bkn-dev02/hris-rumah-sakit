<?php

namespace Modules\Schedule\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Master\Models\Shift;

class IjinRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $replacementShift = $this->resource->replacementShift ?? $this->resource->replacementSchedule?->shift;

        return [
            'id' => $this->resource->id,
            'status' => $this->resource->status,
            'target_date' => $this->resource->target_date?->format('Y-m-d'),
            'replacement_date' => $this->resource->replacement_date?->format('Y-m-d'),
            'target_shift' => $this->formatShift($this->resource->targetSchedule?->shift),
            'replacement_shift' => $this->formatShift($replacementShift),
            'reason' => $this->resource->reason,
            'rejection_reason' => $this->resource->rejection_reason,
            'processed_by_name' => $this->resource->approver?->name,
            'processed_at' => $this->resource->approved_at?->toISOString(),
            'created_at' => $this->resource->created_at?->toISOString(),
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
