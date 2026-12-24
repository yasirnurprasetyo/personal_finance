<?php

namespace App\Http\Requests\Liability;

use App\Enums\LiabilityEventType;
use App\Http\Requests\Concerns\NormalizesInput;
use App\Http\Requests\Concerns\ReadsIdempotencyKey;
use App\Models\Liability;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordLiabilityEventRequest extends FormRequest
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
            && $user->can('recordEvent', $liability);
    }

    protected function prepareForValidation(): void
    {
        $this->prepareIdempotencyKey();
        $this->normalizeUpperEnum('event_type');
        $this->normalizeUpperEnum('adjustment_direction');
        $this->normalizeNullableString('description');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['sometimes', 'required', 'string', 'max:150'],
            'event_type' => ['required', 'string', Rule::enum(LiabilityEventType::class)],
            'event_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required_unless:event_type,REPAYMENT', 'nullable', 'numeric', 'gt:0'],
            'principal_amount' => ['required_if:event_type,REPAYMENT', 'nullable', 'numeric', 'gt:0'],
            'interest_amount' => ['nullable', 'numeric', 'min:0'],
            'is_opening_balance' => ['nullable', 'boolean'],
            'adjustment_direction' => ['required_if:event_type,LIABILITY_ADJUSTMENT', 'nullable', 'string', Rule::in(['INCREASE', 'DECREASE'])],
            'cash_bank_account_id' => ['required_if:event_type,REPAYMENT', 'nullable', 'uuid'],
            'counterpart_coa_id' => ['nullable', 'uuid'],
            'interest_expense_coa_id' => ['nullable', 'uuid'],
            'description' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'event_type.required' => 'Jenis peristiwa kewajiban wajib dipilih.',
            'event_date.required' => 'Tanggal peristiwa wajib diisi.',
            'amount.required_unless' => 'Nominal peristiwa wajib diisi.',
            'principal_amount.required_if' => 'Jumlah pembayaran pokok wajib diisi untuk pembayaran kewajiban.',
            'adjustment_direction.required_if' => 'Arah penyesuaian (INCREASE/DECREASE) wajib dipilih.',
            'description.required' => 'Keterangan atau alasan peristiwa wajib diisi.',
        ];
    }
}
