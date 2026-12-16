<?php

namespace App\Http\Requests\Category;

use App\Enums\CategoryType;
use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\Category;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCategoryRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user !== null
            && $workspace instanceof Workspace
            && $user->can('create', [Category::class, $workspace]);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeTrimmedString('name');
        $this->normalizeUpperEnum('type');
        $this->normalizeNullableString('parent_id');
        $this->normalizeNullableString('linked_coa_id');
        $this->normalizeNullableString('description');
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
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'type' => ['required', 'string', Rule::enum(CategoryType::class)],
            'parent_id' => ['nullable', 'uuid'],
            'linked_coa_id' => ['nullable', 'uuid'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama kategori wajib diisi.',
            'name.max' => 'Nama kategori maksimal 120 karakter.',
            'type.required' => 'Tipe kategori wajib dipilih.',
            'type.Illuminate\Validation\Rules\Enum' => 'Tipe kategori harus INCOME atau EXPENSE.',
            'parent_id.uuid' => 'Kategori induk harus berupa UUID yang valid.',
            'linked_coa_id.uuid' => 'Akun COA tertaut harus berupa UUID yang valid.',
            'description.max' => 'Deskripsi maksimal 500 karakter.',
            'is_active.boolean' => 'Status aktif harus berupa boolean.',
        ];
    }
}
