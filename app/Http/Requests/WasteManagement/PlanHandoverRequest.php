<?php

namespace App\Http\Requests\WasteManagement;

use Illuminate\Foundation\Http\FormRequest;

class PlanHandoverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && app(\App\Services\PlanHandover::class)->permitted($this->user());
    }

    public function rules(): array
    {
        return ['action' => ['required', 'in:claim,offer,accept,withdraw,assign'], 'version' => ['required', 'integer', 'min:0'],
            'recipient' => ['required_if:action,offer,assign', 'nullable', 'uuid'], 'reason' => ['required_if:action,offer,assign,withdraw', 'nullable', 'string', 'max:300']];
    }

    public function messages(): array
    {
        return ['recipient.required_if' => 'Pilih petugas penerima.', 'reason.required_if' => 'Isi alasan serah terima.', 'reason.max' => 'Alasan maksimal 300 karakter.'];
    }
}
