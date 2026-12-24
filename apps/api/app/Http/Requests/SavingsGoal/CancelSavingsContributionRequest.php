<?php

namespace App\Http\Requests\SavingsGoal;

use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\SavingsGoal;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;

class CancelSavingsContributionRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');
        $goal = $this->route('goal');

        return $user !== null
            && $workspace instanceof Workspace
            && $goal instanceof SavingsGoal
            && $user->can('update', $goal);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeNullableString('reason');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
