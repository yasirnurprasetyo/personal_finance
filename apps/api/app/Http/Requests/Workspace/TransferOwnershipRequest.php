<?php

namespace App\Http\Requests\Workspace;

use Illuminate\Foundation\Http\FormRequest;

class TransferOwnershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('target_user_id')) {
            $this->merge([
                'target_user_id' => trim((string) $this->input('target_user_id')),
            ]);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'target_user_id' => ['required', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'target_user_id.required' => 'Pengguna tujuan transfer kepemilikan wajib dipilih.',
            'target_user_id.uuid' => 'Format ID pengguna tujuan tidak valid.',
        ];
    }
}
