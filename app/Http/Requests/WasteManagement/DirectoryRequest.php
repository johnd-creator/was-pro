<?php

namespace App\Http\Requests\WasteManagement;

use Illuminate\Foundation\Http\FormRequest;

class DirectoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('team.view') ?? false;
    }

    public function rules(): array
    {
        return ['search' => ['nullable', 'string', 'max:200'], 'role' => ['nullable', 'string', 'max:255'], 'status' => ['nullable', 'in:active,inactive,all'], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000']];
    }

    public function messages(): array
    {
        return ['search.max' => 'Nama terlalu panjang.', 'status.in' => 'Status tim tidak valid.', 'page.min' => 'Nomor halaman tidak valid.'];
    }
}
