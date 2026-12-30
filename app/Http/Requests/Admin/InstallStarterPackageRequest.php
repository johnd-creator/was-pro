<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class InstallStarterPackageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'confirm_code' => ['required', 'string', \Illuminate\Validation\Rule::in([$this->route('organization')->code])],
        ];
    }

    public function messages(): array
    {
        return [
            'confirm_code.required' => 'Konfirmasi kode organisasi wajib diisi.',
            'confirm_code.in' => 'Kode organisasi konfirmasi tidak sesuai.',
        ];
    }
}
