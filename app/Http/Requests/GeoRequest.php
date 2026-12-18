<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GeoRequest extends FormRequest
{
    public function rules(): array
    {
        $point = 'required_unless:geotag.method,exception';

        return [
            'geotag' => ['required', 'array:method,latitude,longitude,accuracy,captured_at,reason,photo'],
            'geotag.method' => ['required', 'in:gps,manual,exception'],
            'geotag.latitude' => [$point, 'nullable', 'numeric', 'between:-90,90'],
            'geotag.longitude' => [$point, 'nullable', 'numeric', 'between:-180,180'],
            'geotag.accuracy' => ['required_if:geotag.method,gps', 'nullable', 'numeric', 'between:0.01,1000000'],
            'geotag.captured_at' => [$point, 'nullable', 'date', 'regex:/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(\.\d+)?(Z|[+-]\d\d:\d\d)$/', 'before_or_equal:'.now()->addMinutes(5)->toIso8601String()],
            'geotag.reason' => ['nullable', 'string', 'min:5', 'max:500'],
            'geotag.photo' => ['nullable', 'file', 'max:4096', 'mimes:jpeg,jpg,png,webp', 'dimensions:max_width=6000,max_height=6000']];
    }

    public function messages(): array
    {
        return ['geotag.required' => 'Tambahkan lokasi atau jelaskan kendalanya.', 'geotag.photo.*' => 'Gunakan JPG, PNG atau WebP hingga 4 MB dan 6000 piksel.', 'geotag.reason.*' => 'Tulis alasan sepanjang 5–500 karakter.', 'geotag.captured_at.*' => 'Periksa jam perangkat lalu ambil ulang lokasi.', 'geotag.*.*' => 'Periksa koordinat dan akurasi lokasi.'];
    }
}
