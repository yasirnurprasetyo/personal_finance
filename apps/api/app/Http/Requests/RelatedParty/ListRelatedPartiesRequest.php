<?php

namespace App\Http\Requests\RelatedParty;

use App\Enums\PartyType;
use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\RelatedParty;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListRelatedPartiesRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user !== null
            && $workspace instanceof Workspace
            && $user->can('viewAny', [RelatedParty::class, $workspace]);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeNullableString('search');
        $this->normalizeUpperEnum('party_type');
        $this->normalizeBooleanInput('is_active');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:150'],
            'party_type' => ['nullable', 'string', Rule::enum(PartyType::class)],
            'is_active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'party_type.Illuminate\Validation\Rules\Enum' => 'Tipe pihak terkait harus CUSTOMER, SUPPLIER, EMPLOYEE, atau OTHER.',
            'is_active.boolean' => 'Filter status aktif harus berupa boolean.',
            'per_page.integer' => 'Jumlah data per halaman harus berupa angka.',
            'per_page.min' => 'Jumlah data per halaman minimal 1.',
            'per_page.max' => 'Jumlah data per halaman maksimal 100.',
        ];
    }
}
