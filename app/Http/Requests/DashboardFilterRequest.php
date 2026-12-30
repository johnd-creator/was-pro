<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DashboardFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'review' => ['sometimes', 'string', 'in:all,b3,hauling,faba'],
            'review_page' => ['sometimes', 'integer', 'min:1'],
            'queue' => ['sometimes', 'string', 'in:revision,waiting,help'],
            'queue_page' => ['sometimes', 'integer', 'min:1'],
            'month' => ['nullable', 'date_format:Y-m'],
            'organization_id' => ['nullable', 'uuid', 'exists:organizations,id'],
        ];
    }

    public function messages(): array
    {
        return ['queue.in' => 'Pilih status pekerjaan yang tersedia.', 'queue_page.integer' => 'Nomor halaman harus berupa angka.', 'queue_page.min' => 'Halaman dimulai dari satu.'];
    }
}
