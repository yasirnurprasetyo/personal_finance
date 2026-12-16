<?php

namespace App\Http\Requests\Category;

use App\Enums\CategoryType;
use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\Category;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListCategoriesRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user !== null
            && $workspace instanceof Workspace
            && $user->can('viewAny', [Category::class, $workspace]);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeNullableString('search');
        $this->normalizeUpperEnum('type');
        $this->normalizeBooleanInput('is_active');
        $this->normalizeNullableString('parent_id');
        $this->normalizeBooleanInput('root_only');
        $this->normalizeBooleanInput('tree');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', 'string', Rule::enum(CategoryType::class)],
            'is_active' => ['nullable', 'boolean'],
            'parent_id' => ['nullable', 'uuid'],
            'root_only' => ['nullable', 'boolean'],
            'tree' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.Illuminate\Validation\Rules\Enum' => 'Tipe kategori harus INCOME atau EXPENSE.',
            'is_active.boolean' => 'Filter status aktif harus berupa boolean.',
            'parent_id.uuid' => 'Filter kategori induk harus berupa UUID yang valid.',
            'root_only.boolean' => 'Filter root_only harus berupa boolean.',
            'tree.boolean' => 'Parameter tree harus berupa boolean.',
            'per_page.integer' => 'Jumlah data per halaman harus berupa angka.',
            'per_page.min' => 'Jumlah data per halaman minimal 1.',
            'per_page.max' => 'Jumlah data per halaman maksimal 100.',
        ];
    }
}
