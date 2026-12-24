<?php

namespace App\Http\Requests\Budget;

use App\Enums\BudgetPeriodType;
use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\Budget;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBudgetRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user !== null
            && $workspace instanceof Workspace
            && $user->can('create', [Budget::class, $workspace]);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeTrimmedString('name');
        $this->normalizeUpperEnum('period_type');
        $this->normalizeNullableString('description');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'period_type' => ['required', 'string', Rule::enum(BudgetPeriodType::class)],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'items' => ['nullable', 'array'],
            'items.*.category_id' => ['required', 'uuid'],
            'items.*.planned_amount' => ['required', 'numeric', 'gt:0'],
            'items.*.description' => ['nullable', 'string', 'max:1000'],
            'status' => ['prohibited'],
            'budget_number' => ['prohibited'],
            'workspace_id' => ['prohibited'],
            'created_by' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama anggaran wajib diisi.',
            'period_type.required' => 'Jenis periode anggaran wajib dipilih.',
            'start_date.required' => 'Tanggal mulai anggaran wajib diisi.',
            'end_date.required' => 'Tanggal berakhir anggaran wajib diisi.',
            'end_date.after_or_equal' => 'Tanggal berakhir anggaran tidak boleh lebih kecil dari tanggal mulai.',
            'items.*.category_id.required' => 'Kategori item anggaran wajib dipilih.',
            'items.*.planned_amount.required' => 'Nominal rencana item anggaran wajib diisi.',
            'items.*.planned_amount.gt' => 'Nominal rencana item anggaran harus lebih besar dari nol.',
        ];
    }
}
