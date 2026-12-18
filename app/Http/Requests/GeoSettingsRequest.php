<?php

namespace App\Http\Requests;

use App\Services\GeoService;
use Illuminate\Foundation\Http\FormRequest;

class GeoSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isSuperAdmin();
    }

    public function rules(): array
    {
        $events = implode(',', GeoService::EVENTS);

        return ['modes' => ['required', 'array:'.$events, 'required_array_keys:'.$events], 'modes.*' => ['required', 'in:optional,required,off'],
            'accuracy' => ['required', 'integer', 'between:1,5000'], 'exceptions' => ['required', 'boolean'],
            'roles' => ['present', 'array', 'max:100'], 'roles.*' => ['uuid', 'exists:roles,id'],
            'areas' => ['present', 'array', 'max:100'], 'areas.*' => ['array:name,event,latitude,longitude,radius'],
            'areas.*.event' => ['required', 'in:'.$events], 'areas.*.name' => ['required', 'string', 'max:80'],
            'areas.*.latitude' => ['required', 'numeric', 'between:-90,90'], 'areas.*.longitude' => ['required', 'numeric', 'between:-180,180'], 'areas.*.radius' => ['required', 'integer', 'between:1,100000']];
    }

    public function messages(): array
    {
        return ['areas.*.*.*' => 'Periksa nama, kegiatan, koordinat dan radius area (1–100.000 m).', 'accuracy.*' => 'Batas akurasi harus 1–5.000 meter.', 'modes.*.*' => 'Pilih kebijakan lokasi yang tersedia.', 'roles.*.*' => 'Peran tidak tersedia.'];
    }
}
