<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Services\TeamPasswordResetService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * AK-03 assisted password recovery request. The target is resolved by ID
 * inside the actor's organization; the destination address is never taken
 * from user input.
 */
class SendTeamPasswordResetRequest extends FormRequest
{
    public function __construct(private readonly TeamPasswordResetService $resets)
    {
        parent::__construct();
    }

    /**
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        // Only the target ID is accepted; any submitted destination address is ignored.
        return $this->only('user_id');
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $actor = $this->user();

        return $actor instanceof User
            && $this->resets->canUse($actor)
            && $actor->hasPermission('users.send_password_reset')
            && $actor->organization_id !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $actor = $this->user();

        return [
            'user_id' => [
                'required',
                'uuid',
                \Illuminate\Validation\Rule::in([(string) $this->route('user')]),
                // Resolve within the actor's organization so foreign IDs fail
                // validation without revealing the owner.
                \Illuminate\Validation\Rule::exists('users', 'id')
                    ->where('organization_id', $actor?->organization_id),
            ],
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.required' => 'Pilih anggota tim terlebih dahulu.',
            'user_id.in' => 'Konfirmasi anggota tim tidak cocok.',
            'user_id.uuid' => 'Anggota tim tidak valid.',
            'user_id.exists' => 'Anggota tim tidak ditemukan di organisasi Anda.',
        ];
    }
}
