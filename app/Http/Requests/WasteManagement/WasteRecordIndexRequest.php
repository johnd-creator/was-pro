<?php

namespace App\Http\Requests\WasteManagement;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WasteRecordIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:200'],
            'sort' => ['nullable', Rule::in(['latest', 'oldest', 'quantity_high', 'quantity_low'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'month' => ['nullable', 'date_format:Y-m'],
            'start_date' => ['nullable', 'required_with:end_date', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'required_with:start_date', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'attention' => ['nullable', Rule::in(['all', 'expired', 'expiring_soon', 'critical', 'backlog', 'pending', 'fresh', 'completed'])],
            'expiry' => ['nullable', Rule::in(['expired'])],
            'as_of' => ['required_with:expiry', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'unit' => ['nullable', 'string', 'max:30'],
            'organization_id' => ['nullable', 'uuid', 'exists:organizations,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'attention.in' => 'Filter perhatian tidak valid.',
            'month.date_format' => 'Bulan harus berformat YYYY-MM.',
            'start_date.required_with' => 'Tanggal awal wajib diisi bersama tanggal akhir.',
            'end_date.required_with' => 'Tanggal akhir wajib diisi bersama tanggal awal.',
            'start_date.date_format' => 'Tanggal awal harus berformat YYYY-MM-DD.',
            'end_date.date_format' => 'Tanggal akhir harus berformat YYYY-MM-DD.',
            'end_date.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal awal.',
            'expiry.in' => 'Filter masa simpan tidak valid.',
            'as_of.required_with' => 'Tanggal snapshot wajib diisi.',
            'as_of.date_format' => 'Tanggal snapshot harus berformat YYYY-MM-DD.',
            'as_of.before_or_equal' => 'Tanggal snapshot tidak boleh melewati hari ini.',
            'unit.max' => 'Satuan maksimal 30 karakter.',
            'organization_id.exists' => 'Organisasi tidak ditemukan.',
        ];
    }
}
