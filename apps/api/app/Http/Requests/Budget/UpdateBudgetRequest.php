<?php

namespace App\Http\Requests\Budget;

use App\Enums\BudgetPeriodType;
use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\Budget;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBudgetRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'period_type' => ['sometimes', 'required', 'string', Rule::enum(BudgetPeriodType::class)],
            'start_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'end_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'status' => ['prohibited'],
            'budget_number' => ['prohibited'],
            'workspace_id' => ['prohibited'],
        ];
    }
}
