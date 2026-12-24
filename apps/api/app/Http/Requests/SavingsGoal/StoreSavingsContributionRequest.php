<?php

namespace App\Http\Requests\SavingsGoal;

use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\SavingsGoal;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;

class StoreSavingsContributionRequest extends FormRequest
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
        $this->normalizeNullableString('description');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'contribution_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'description' => ['nullable', 'string', 'max:1000'],
            'transfer_transaction_id' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'contribution_date.required' => 'Tanggal kontribusi wajib diisi.',
            'amount.required' => 'Nominal kontribusi wajib diisi.',
            'amount.gt' => 'Nominal kontribusi harus lebih besar dari nol.',
        ];
    }
}
