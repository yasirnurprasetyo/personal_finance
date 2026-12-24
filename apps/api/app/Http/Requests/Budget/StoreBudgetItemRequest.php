<?php

namespace App\Http\Requests\Budget;

use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\Budget;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;

class StoreBudgetItemRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');
        $budget = $this->route('budget');

        return $user !== null
            && $workspace instanceof Workspace
            && $budget instanceof Budget
            && $user->can('update', $budget);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeNullableString('description');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'category_id' => ['required', 'uuid'],
            'planned_amount' => ['required', 'numeric', 'gt:0'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'category_id.required' => 'Kategori pengeluaran wajib dipilih.',
            'planned_amount.required' => 'Nominal rencana alokasi wajib diisi.',
            'planned_amount.gt' => 'Nominal rencana alokasi harus lebih besar dari nol.',
        ];
    }
}
