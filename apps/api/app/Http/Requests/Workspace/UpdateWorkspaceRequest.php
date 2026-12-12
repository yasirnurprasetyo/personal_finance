<?php

namespace App\Http\Requests\Workspace;

use App\Enums\WorkspaceType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWorkspaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('name')) {
            $this->merge([
                'name' => trim((string) $this->input('name')),
            ]);
        }

        if ($this->has('type')) {
            $this->merge([
                'type' => strtoupper(trim((string) $this->input('type'))),
            ]);
        }

        if ($this->has('description')) {
            $description = trim((string) $this->input('description'));
            $this->merge([
                'description' => $description === '' ? null : $description,
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:120'],
            'type' => ['sometimes', 'required', 'string', Rule::enum(WorkspaceType::class)],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama workspace wajib diisi.',
            'name.min' => 'Nama workspace minimal 2 karakter.',
            'name.max' => 'Nama workspace maksimal 120 karakter.',
            'type.required' => 'Tipe workspace wajib dipilih.',
            'type.Illuminate\Validation\Rules\Enum' => 'Tipe workspace harus PERSONAL, FAMILY, atau SHARED.',
            'description.max' => 'Deskripsi maksimal 500 karakter.',
        ];
    }
}
