<?php

namespace App\Http\Requests\WasteManagement;

class B3DashboardRequest extends WasteBalanceRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'attention_page' => ['sometimes', 'required', 'integer', 'min:1']];
    }

    public function messages(): array
    {
        return [...parent::messages(),
            'attention_page.required' => 'Halaman prioritas wajib diisi.',
            'attention_page.integer' => 'Halaman prioritas harus berupa bilangan bulat.',
            'attention_page.min' => 'Halaman prioritas minimal 1.',
        ];
    }
}
