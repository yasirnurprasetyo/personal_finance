<?php

namespace App\Http\Requests\CashBank;

use App\Enums\CashBankAccountType;
use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\CashBankAccount;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCashBankAccountRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user !== null
            && $workspace instanceof Workspace
            && $user->can('create', [CashBankAccount::class, $workspace]);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeNullableString('linked_coa_id');
        $this->normalizeTrimmedString('name');
        $this->normalizeUpperEnum('account_type');
        $this->normalizeNullableString('institution_name');
        $this->normalizeNullableString('account_number');
        $this->normalizeNullableString('description');
        if ($this->has('is_active')) {
            $this->normalizeBooleanInput('is_active');
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'linked_coa_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'min:1', 'max:150'],
            'account_type' => ['required', 'string', Rule::enum(CashBankAccountType::class)],
            'institution_name' => ['nullable', 'string', 'max:150'],
            'account_number' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'balance' => ['prohibited'],
            'current_balance' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'linked_coa_id.required' => 'Akun COA tertaut wajib dipilih.',
            'linked_coa_id.uuid' => 'Akun COA tertaut harus berupa UUID yang valid.',
            'name.required' => 'Nama akun Kas & Bank wajib diisi.',
            'name.max' => 'Nama akun Kas & Bank maksimal 150 karakter.',
            'account_type.required' => 'Tipe akun Kas & Bank wajib dipilih.',
            'account_type.Illuminate\Validation\Rules\Enum' => 'Tipe akun Kas & Bank harus CASH, BANK, atau E_WALLET.',
            'institution_name.max' => 'Nama institusi maksimal 150 karakter.',
            'account_number.max' => 'Nomor rekening maksimal 100 karakter.',
            'description.max' => 'Deskripsi maksimal 500 karakter.',
            'is_active.boolean' => 'Status aktif harus berupa boolean.',
            'balance.prohibited' => 'Saldo tidak boleh disimpan atau diatur secara manual.',
            'current_balance.prohibited' => 'Saldo saat ini tidak boleh disimpan atau diatur secara manual.',
        ];
    }
}
