<?php

namespace App\Http\Requests\WasteManagement;

use Illuminate\Foundation\Http\FormRequest;

class HaulingScheduleRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'decision' => ['required', 'in:request,approve,reject'],
            'schedule_request_id' => ['required_unless:decision,request', 'nullable', 'uuid'],
            'requested_date' => ['required_if:decision,request', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.app(\App\Services\HaulingPlans::class)->actualDateLimit()],
            'reason' => ['required_unless:decision,approve', 'nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return ['reason.required_unless' => 'Isi alasan perubahan atau penolakan.', 'requested_date.after_or_equal' => 'Pilih hari ini atau setelahnya.', 'requested_date.required_if' => 'Pilih tanggal baru.', 'reason.max' => 'Gunakan maksimal 500 karakter.'];
    }
}
