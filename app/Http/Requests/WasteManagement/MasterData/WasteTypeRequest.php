<?php

namespace App\Http\Requests\WasteManagement\MasterData;

use App\Concerns\WasteValidationRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WasteTypeRequest extends FormRequest
{
    use WasteValidationRules;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = $this->getWasteTypeRules();

        // Handle unique validation for updates
        if ($this->isMethod('PUT') || $this->isMethod('PATCH')) {
            $wasteTypeId = $this->route('wasteType')?->id;
            $rules['code'] = ['required', 'string', 'max:50', Rule::unique('waste_types')->ignore($wasteTypeId)];
            if ($wasteTypeId && $this->route('wasteType')->wasteRecords()->withTrashed()->exists()) {
                $type = $this->route('wasteType');
                $rules['code'][] = Rule::in([$type->code]);
                $rules['storage_period_days'][] = Rule::in([$type->storage_period_days]);
            }
        }

        return $rules;
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->getCustomMessages(),
            'code.in' => 'Kode sudah digunakan pada catatan limbah. Buat jenis limbah baru untuk kode lain.',
            'storage_period_days.in' => 'Masa simpan sudah digunakan pada catatan limbah. Buat jenis limbah baru untuk masa simpan berbeda.',
        ];
    }
}
