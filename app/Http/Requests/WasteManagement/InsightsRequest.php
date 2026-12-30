<?php

namespace App\Http\Requests\WasteManagement;

use Illuminate\Foundation\Http\FormRequest;

class InsightsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && ! $user->isSuperAdmin() && $user->organization_id && ($user->hasRole('supervisor') || $user->hasRole('coordinator'))
            && $user->organization_id === app(\App\Services\OperationalInbox::class)->organization()?->id
            && $user->hasPermission('waste_hauling.view_all') && $user->hasPermission('waste_records.view_all')
            && (! $this->boolean('export') || $user->hasPermission('b3_reports.export'));
    }

    public function rules(): array
    {
        return ['from' => ['required_with:to', 'date_format:Y-m-d'], 'to' => ['required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'],
            'unit' => ['nullable', 'string', 'max:50'], 'export' => ['sometimes', 'boolean'], 'late' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'between:1,1000000']];
    }

    public function messages(): array
    {
        return ['from.date_format' => 'Tanggal awal tidak valid.', 'to.after_or_equal' => 'Tanggal akhir mendahului tanggal awal.', 'unit.max' => 'Satuan terlalu panjang.'];
    }
}
