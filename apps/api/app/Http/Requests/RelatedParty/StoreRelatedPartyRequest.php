<?php

namespace App\Http\Requests\RelatedParty;

use App\Enums\PartyType;
use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\RelatedParty;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRelatedPartyRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user !== null
            && $workspace instanceof Workspace
            && $user->can('create', [RelatedParty::class, $workspace]);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeTrimmedString('name');
        $this->normalizeUpperEnum('party_type');
        $this->normalizeNullableString('email');
        $this->normalizeNullableString('phone');
        $this->normalizeNullableString('address');
        $this->normalizeNullableString('notes');
        if ($this->has('is_active')) {
            $this->normalizeBooleanInput('is_active');
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:150'],
            'party_type' => ['required', 'string', Rule::enum(PartyType::class)],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama pihak terkait wajib diisi.',
            'name.max' => 'Nama pihak terkait maksimal 150 karakter.',
            'party_type.required' => 'Tipe pihak terkait wajib dipilih.',
            'party_type.Illuminate\Validation\Rules\Enum' => 'Tipe pihak terkait harus CUSTOMER, SUPPLIER, EMPLOYEE, atau OTHER.',
            'email.email' => 'Format email tidak valid.',
            'email.max' => 'Email maksimal 150 karakter.',
            'phone.max' => 'Nomor telepon maksimal 50 karakter.',
            'address.max' => 'Alamat maksimal 500 karakter.',
            'notes.max' => 'Catatan maksimal 1000 karakter.',
            'is_active.boolean' => 'Status aktif harus berupa boolean.',
        ];
    }
}
