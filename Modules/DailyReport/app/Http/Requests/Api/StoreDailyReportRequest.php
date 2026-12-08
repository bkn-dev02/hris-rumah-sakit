<?php

namespace Modules\DailyReport\Http\Requests\Api;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreDailyReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'title' => ['required', 'string', 'max:150'],
            'activities' => ['required', 'array', 'min:1'],
            'activities.*' => ['required', 'string'],
            'obstacles' => ['nullable', 'array'],
            'obstacles.*' => ['string'],
            'plans' => ['nullable', 'array'],
            'plans.*' => ['string'],
            'photos' => ['nullable', 'array', 'max:5'],
            'photos.*' => ['image', 'max:5120'],
        ];
    }

    public function attributes(): array
    {
        return [
            'date' => 'tanggal',
            'title' => 'judul',
            'activities' => 'kegiatan',
            'obstacles' => 'kendala',
            'plans' => 'rencana',
            'photos' => 'foto',
        ];
    }

    public function messages(): array
    {
        return [
            'date.required' => 'Tanggal wajib diisi.',
            'date.date_format' => 'Format tanggal harus Y-m-d.',
            'date.before_or_equal' => 'Tanggal tidak boleh di masa depan.',
            'title.required' => 'Judul wajib diisi.',
            'title.max' => 'Judul maksimal 150 karakter.',
            'activities.required' => 'Kegiatan wajib diisi.',
            'activities.array' => 'Kegiatan harus berupa daftar.',
            'activities.min' => 'Minimal satu kegiatan wajib diisi.',
            'activities.*.required' => 'Setiap kegiatan wajib diisi.',
            'activities.*.string' => 'Setiap kegiatan harus berupa teks.',
            'obstacles.array' => 'Kendala harus berupa daftar.',
            'obstacles.*.string' => 'Setiap kendala harus berupa teks.',
            'plans.array' => 'Rencana harus berupa daftar.',
            'plans.*.string' => 'Setiap rencana harus berupa teks.',
            'photos.array' => 'Foto harus berupa daftar.',
            'photos.max' => 'Maksimal 5 foto.',
            'photos.*.image' => 'Setiap foto harus berupa gambar.',
            'photos.*.max' => 'Ukuran foto maksimal 5MB.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors(),
        ], 422));
    }
}
