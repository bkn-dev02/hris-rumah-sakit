<?php

namespace Modules\DailyReport\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;
use Modules\Master\Models\Shift;

class DailyReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $schedule = $this->resource->schedule;

        return [
            'id' => $this->resource->id,
            'date' => $schedule?->date?->format('Y-m-d'),
            'title' => $this->resource->title,
            'activities' => $this->itemsByType('activity'),
            'obstacles' => $this->itemsByType('obstacle'),
            'plans' => $this->itemsByType('plan'),
            'shift' => $this->formatShift($schedule?->shift),
            'photos' => $this->resource->photos->map(fn ($photo) => [
                'id' => $photo->id,
                'url' => Storage::disk('public')->url($photo->file_path),
            ])->values()->all(),
        ];
    }

    protected function itemsByType(string $type): array
    {
        return $this->resource->items
            ->where('type', $type)
            ->sortBy('sort_order')
            ->pluck('content')
            ->values()
            ->all();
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
