<?php

namespace App\Http\Requests\Liability;

use App\Http\Requests\Concerns\NormalizesInput;
use App\Http\Requests\Concerns\ReadsIdempotencyKey;
use App\Models\Liability;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;

class RepayLiabilityRequest extends FormRequest
{
    use NormalizesInput, ReadsIdempotencyKey;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');
        $liability = $this->route('liability');

        return $user !== null
            && $workspace instanceof Workspace
            && $liability instanceof Liability
            && $user->can('repay', $liability);
    }

    protected function prepareForValidation(): void
    {
        $this->prepareIdempotencyKey();
        $this->normalizeNullableString('description');
        if (! $this->has('event_date') && $this->has('repayment_date')) {
            $this->merge(['event_date' => $this->input('repayment_date')]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['sometimes', 'required', 'string', 'max:150'],
            'event_date' => ['required', 'date_format:Y-m-d'],
            'principal_amount' => ['required', 'numeric', 'gt:0'],
            'interest_amount' => ['nullable', 'numeric', 'min:0'],
            'cash_bank_account_id' => ['required', 'uuid'],
            'interest_expense_coa_id' => ['nullable', 'uuid'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'event_date.required' => 'Tanggal pembayaran wajib diisi.',
            'principal_amount.required' => 'Jumlah pembayaran pokok wajib diisi.',
            'principal_amount.gt' => 'Jumlah pembayaran pokok harus lebih besar dari nol.',
            'interest_amount.min' => 'Jumlah bunga tidak boleh negatif.',
            'cash_bank_account_id.required' => 'Akun Kas & Bank pembayaran wajib dipilih.',
        ];
    }
}
