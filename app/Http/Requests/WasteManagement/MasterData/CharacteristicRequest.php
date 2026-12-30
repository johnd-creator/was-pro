<?php

namespace App\Http\Requests\WasteManagement\MasterData;

use App\Concerns\WasteValidationRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CharacteristicRequest extends FormRequest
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
        $rules = $this->getCharacteristicRules();

        // Handle unique validation for updates
        if ($this->isMethod('PUT') || $this->isMethod('PATCH')) {
            $characteristicId = $this->route('characteristic')?->id;
            $rules['code'] = ['required', 'string', 'max:50', Rule::unique('waste_characteristics')->ignore($characteristicId)];
            $parent = $this->route('characteristic');
            if ($parent?->is_active && $this->has('is_active') && ! $this->boolean('is_active') && $parent->wasteTypes()->where('is_active', true)->exists()) {
                $rules['is_active'][] = 'accepted';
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
            'is_active.accepted' => 'Pindahkan atau nonaktifkan jenis limbah terkait terlebih dahulu.',
        ];
    }
}
