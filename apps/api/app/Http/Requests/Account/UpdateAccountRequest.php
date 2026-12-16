<?php

namespace App\Http\Requests\Account;

use App\Enums\AccountType;
use App\Enums\NormalBalance;
use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAccountRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user !== null
            && $workspace instanceof Workspace
            && $user->can('manageMasterData', $workspace);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeTrimmedString('code');
        $this->normalizeTrimmedString('name');
        $this->normalizeUpperEnum('account_type');
        $this->normalizeUpperEnum('normal_balance');
        $this->normalizeNullableString('parent_id');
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
            'code' => ['sometimes', 'required', 'string', 'min:1', 'max:50'],
            'name' => ['sometimes', 'required', 'string', 'min:1', 'max:150'],
            'account_type' => ['sometimes', 'required', 'string', Rule::enum(AccountType::class)],
            'normal_balance' => ['sometimes', 'required', 'string', Rule::enum(NormalBalance::class)],
            'parent_id' => ['nullable', 'uuid'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'Kode akun wajib diisi.',
            'code.max' => 'Kode akun maksimal 50 karakter.',
            'name.required' => 'Nama akun wajib diisi.',
            'name.max' => 'Nama akun maksimal 150 karakter.',
            'account_type.required' => 'Tipe akun wajib dipilih.',
            'account_type.Illuminate\Validation\Rules\Enum' => 'Tipe akun harus ASSET, LIABILITY, EQUITY, INCOME, atau EXPENSE.',
            'normal_balance.required' => 'Saldo normal wajib dipilih.',
            'normal_balance.Illuminate\Validation\Rules\Enum' => 'Saldo normal harus DEBIT atau CREDIT.',
            'parent_id.uuid' => 'Akun induk harus berupa UUID yang valid.',
            'description.max' => 'Deskripsi maksimal 500 karakter.',
            'is_active.boolean' => 'Status aktif harus berupa boolean.',
        ];
    }
}
