<?php

namespace App\Http\Requests\WasteManagement;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MobilePlanCalendarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'status' => ['nullable', Rule::in(['pending_approval', 'approved', 'rejected', 'closed'])],
        ];
    }

    public function messages(): array
    {
        return ['to.after_or_equal' => 'Tanggal akhir harus setelah atau sama dengan tanggal awal.'];
    }
}
