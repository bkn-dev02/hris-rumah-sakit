<?php

namespace Modules\Security\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

class ActivityLog extends Model
{
    const UPDATED_AT = null;

    protected $fillable = [
        'log_name',
        'description',
        'event',
        'subject_type',
        'subject_id',
        'causer_type',
        'causer_id',
        'properties',
    ];

    protected function casts(): array
    {
        return [
            'properties' => 'array',
        ];
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function causer(): MorphTo
    {
        return $this->morphTo();
    }

    public function scopeForLog($query, string $logName)
    {
        return $query->where('log_name', $logName);
    }

    public function detailSummary(): string
    {
        $properties = $this->properties;

        if (! is_array($properties) || $properties === []) {
            return '-';
        }

        if ($this->log_name === 'shift_swap') {
            return $this->swapDetailSummary($properties);
        }

        $new = $properties['new'] ?? null;
        $old = $properties['old'] ?? null;

        if (is_array($new) && is_array($old)) {
            $parts = [];

            foreach ($new as $key => $value) {
                if (in_array($key, ['password', 'remember_token', 'created_at', 'updated_at'], true)) {
                    continue;
                }

                if (array_key_exists($key, $old) && $old[$key] != $value) {
                    $parts[] = $key.': '.$this->formatLogValue($old[$key]).' → '.$this->formatLogValue($value);
                }

                if (count($parts) >= 3) {
                    break;
                }
            }

            return $parts !== [] ? implode(' · ', $parts) : 'Tidak ada perubahan yang tercatat';
        }

        $source = is_array($new) ? $new : (is_array($old) ? $old : $properties);

        return $this->preferredLogSummary($source);
    }

    protected function swapDetailSummary(array $properties): string
    {
        $statusLabels = [
            'pending_peer' => 'Menunggu respons rekan',
            'pending_hrd' => 'Menunggu HRD',
            'approved' => 'Disetujui',
            'rejected_peer' => 'Ditolak rekan',
            'rejected_hrd' => 'Ditolak HRD',
            'cancelled' => 'Dibatalkan',
            'expired' => 'Kedaluwarsa',
        ];
        $label = fn ($status) => $statusLabels[$status] ?? $status;
        $parts = [];

        if (! empty($properties['status_from']) && ! empty($properties['status_to'])) {
            $parts[] = $label($properties['status_from']).' → '.$label($properties['status_to']);
        } elseif (! empty($properties['status_to'])) {
            $parts[] = $label($properties['status_to']);
        } elseif (! empty($properties['status'])) {
            $parts[] = $label($properties['status']);
        }

        if (! empty($properties['target_date'])) {
            $dates = Carbon::parse((string) $properties['target_date'])->format('d M Y');

            if (! empty($properties['replacement_date'])) {
                $dates .= ' → '.Carbon::parse((string) $properties['replacement_date'])->format('d M Y');
            }

            $parts[] = $dates;
        }

        foreach (['reason' => 'Alasan', 'peer_rejection_reason' => 'Alasan penolakan rekan', 'hrd_rejection_reason' => 'Alasan penolakan HRD'] as $key => $text) {
            if (! empty($properties[$key])) {
                $parts[] = $text.': '.$properties[$key];
            }
        }

        return $parts !== [] ? implode(' · ', $parts) : $this->preferredLogSummary($properties);
    }

    protected function preferredLogSummary(array $attributes): string
    {
        $parts = [];

        foreach (['name', 'title', 'code'] as $key) {
            if (isset($attributes[$key]) && is_scalar($attributes[$key])) {
                $parts[] = (string) $attributes[$key];
            }

            if (count($parts) >= 2) {
                break;
            }
        }

        if ($parts !== []) {
            return implode(' · ', $parts);
        }

        foreach ($attributes as $key => $value) {
            if (in_array($key, ['id', 'password', 'remember_token', 'created_at', 'updated_at'], true)) {
                continue;
            }

            if (is_scalar($value)) {
                return $key.': '.$this->formatLogValue($value);
            }
        }

        return $this->subject_type ? class_basename($this->subject_type).' #'.$this->subject_id : '-';
    }

    protected function formatLogValue($value): string
    {
        if (is_bool($value)) {
            return $value ? 'Ya' : 'Tidak';
        }

        if ($value === null) {
            return '-';
        }

        if (is_array($value) || is_object($value)) {
            return Str::limit((string) json_encode($value), 40);
        }

        return Str::limit((string) $value, 40);
    }
}
