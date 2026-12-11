<?php

namespace Modules\Attendance\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class StoreCheckOutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'latitude'    => ['required', 'numeric', 'between:-90,90'],
            'longitude'   => ['required', 'numeric', 'between:-180,180'],
            'photo'       => ['required', 'image', 'max:10240'],
            'location_id' => ['required', 'integer', 'exists:attendance_locations,id'],
            'attendance_id' => ['nullable', 'integer', 'exists:attendances,id'],
            'note'        => ['nullable', 'string'],
            'device'      => ['nullable', 'string', 'max:100'],
        ];
    }
}
