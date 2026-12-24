<?php

namespace App\Http\Requests\Liability;

use App\Http\Requests\Concerns\NormalizesInput;
use App\Http\Requests\Concerns\ReadsIdempotencyKey;
use App\Models\Liability;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLiabilityRequest extends FormRequest
{
    use NormalizesInput, ReadsIdempotencyKey;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user !== null
            && $workspace instanceof Workspace
            && $user->can('create', [Liability::class, $workspace]);
    }

    protected function prepareForValidation(): void
    {
        $this->prepareIdempotencyKey();
        $this->normalizeTrimmedString('liability_code');
        $this->normalizeTrimmedString('name');
        $this->normalizeTrimmedString('liability_type');
        $this->normalizeUpperEnum('registration_mode');
        $this->normalizeNullableString('creditor_name');
        $this->normalizeNullableString('description');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['sometimes', 'required', 'string', 'max:150'],
            'liability_code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
            'liability_type' => ['required', 'string', 'max:50'],
            'liability_coa_id' => ['required', 'uuid'],
            'registration_mode' => ['nullable', 'string', Rule::in(['HISTORICAL', 'OPENING_BALANCE', 'RECOGNITION'])],
            'creditor_name' => ['nullable', 'string', 'max:150'],
            'related_party_id' => ['nullable', 'uuid'],
            'initial_amount' => ['nullable', 'numeric', 'min:0'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'effective_date' => ['required_if:registration_mode,OPENING_BALANCE', 'nullable', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'interest_rate' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'cash_bank_account_id' => ['nullable', 'uuid'],
            'counterpart_coa_id' => ['required_if:registration_mode,OPENING_BALANCE', 'nullable', 'uuid'],
            'description' => ['nullable', 'string', 'max:2000'],
            'outstanding_amount' => ['prohibited'],
            'opening_journal_entry_id' => ['prohibited'],
            'status' => ['prohibited'],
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
            'liability_code.required' => 'Kode kewajiban wajib diisi.',
            'name.required' => 'Nama kewajiban wajib diisi.',
            'liability_type.required' => 'Jenis kewajiban wajib diisi.',
            'liability_coa_id.required' => 'Akun COA kewajiban wajib dipilih.',
            'effective_date.required_if' => 'Tanggal efektif saldo awal wajib diisi saat pengakuan saldo awal.',
            'counterpart_coa_id.required_if' => 'Akun COA lawan wajib dipilih saat pengakuan saldo awal.',
            'outstanding_amount.prohibited' => 'Sisa kewajiban dikelola otomatis dari peristiwa akuntansi.',
            'opening_journal_entry_id.prohibited' => 'Referensi jurnal pembukaan dihasilkan otomatis oleh sistem.',
            'status.prohibited' => 'Status awal kewajiban ditetapkan otomatis sebagai ACTIVE.',
        ];
    }
}
