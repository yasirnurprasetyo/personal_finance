<?php

namespace App\Http\Requests\Budget;

use App\Enums\BudgetPeriodType;
use App\Enums\BudgetStatus;
use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\Budget;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListBudgetsRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user !== null
            && $workspace instanceof Workspace
            && $user->can('viewAny', [Budget::class, $workspace]);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeNullableString('search');
        $this->normalizeUpperEnum('status');
        $this->normalizeUpperEnum('period_type');
        $this->normalizeNullableString('sort_by');
        if ($this->has('sort_direction') && $this->input('sort_direction') !== null) {
            $dir = strtolower(trim((string) $this->input('sort_direction')));
            $this->merge(['sort_direction' => $dir === '' ? null : $dir]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'string', Rule::enum(BudgetStatus::class)],
            'period_type' => ['nullable', 'string', Rule::enum(BudgetPeriodType::class)],
            'sort_by' => ['nullable', 'string', Rule::in([
                'created_at',
                'start_date',
                'end_date',
                'budget_number',
                'name',
            ])],
            'sort_direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
