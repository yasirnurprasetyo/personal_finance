<?php

namespace App\Http\Requests\Asset;

use App\Http\Requests\Concerns\NormalizesInput;
use App\Http\Requests\Concerns\ReadsIdempotencyKey;
use App\Models\Asset;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAssetRequest extends FormRequest
{
    use NormalizesInput, ReadsIdempotencyKey;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user !== null
            && $workspace instanceof Workspace
            && $user->can('create', [Asset::class, $workspace]);
    }

    protected function prepareForValidation(): void
    {
        $this->prepareIdempotencyKey();
        $this->normalizeTrimmedString('asset_code');
        $this->normalizeTrimmedString('name');
        $this->normalizeTrimmedString('asset_category');
        $this->normalizeUpperEnum('registration_mode');
        $this->normalizeUpperEnum('acquisition_source');
        $this->normalizeNullableString('description');
        $this->normalizeNullableString('acquisition_method');
        $this->normalizeNullableString('location');
        $this->normalizeNullableString('notes');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['sometimes', 'required', 'string', 'max:150'],
            'asset_code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
            'asset_category' => ['required', 'string', 'max:80'],
            'asset_coa_id' => ['required', 'uuid'],
            'registration_mode' => ['nullable', 'string', Rule::in(['HISTORICAL', 'OPENING_BALANCE', 'ACQUISITION'])],
            'acquisition_date' => ['nullable', 'date_format:Y-m-d'],
            'effective_date' => ['required_if:registration_mode,OPENING_BALANCE', 'nullable', 'date_format:Y-m-d'],
            'acquisition_cost' => ['nullable', 'numeric', 'min:0'],
            'current_value' => ['nullable', 'numeric', 'min:0'],
            'acquisition_method' => ['nullable', 'string', 'max:50'],
            'acquisition_source' => ['nullable', 'string', Rule::in(['CASH_BANK', 'LIABILITY'])],
            'cash_bank_account_id' => ['nullable', 'uuid'],
            'liability_id' => ['nullable', 'uuid'],
            'counterpart_coa_id' => ['required_if:registration_mode,OPENING_BALANCE', 'nullable', 'uuid'],
            'location' => ['nullable', 'string', 'max:150'],
            'related_party_id' => ['nullable', 'uuid'],
            'description' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'carrying_amount' => ['prohibited'],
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
            'asset_code.required' => 'Kode aset wajib diisi.',
            'name.required' => 'Nama aset wajib diisi.',
            'asset_category.required' => 'Kategori aset wajib diisi.',
            'asset_coa_id.required' => 'Akun COA aset wajib dipilih.',
            'effective_date.required_if' => 'Tanggal efektif saldo awal wajib diisi saat pengakuan saldo awal.',
            'counterpart_coa_id.required_if' => 'Akun COA lawan wajib dipilih saat pengakuan saldo awal.',
            'carrying_amount.prohibited' => 'Nilai tercatat akuntansi dikelola oleh mesin jurnal.',
            'opening_journal_entry_id.prohibited' => 'Referensi jurnal pembukaan dihasilkan otomatis oleh sistem.',
            'status.prohibited' => 'Status awal aset ditetapkan otomatis sebagai ACTIVE.',
        ];
    }
}
