<?php

namespace App\Http\Requests\PaymentMethod;

use App\Enums\PaymentMethodType;
use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePaymentMethodRequest extends FormRequest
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
        $this->normalizeTrimmedString('name');
        $this->normalizeUpperEnum('method_type');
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
            'name' => ['sometimes', 'required', 'string', 'min:1', 'max:120'],
            'method_type' => ['sometimes', 'required', 'string', Rule::enum(PaymentMethodType::class)],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'card_number' => ['prohibited'],
            'pin' => ['prohibited'],
            'cvv' => ['prohibited'],
            'password' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama metode pembayaran wajib diisi.',
            'name.max' => 'Nama metode pembayaran maksimal 120 karakter.',
            'method_type.required' => 'Tipe metode pembayaran wajib dipilih.',
            'method_type.Illuminate\Validation\Rules\Enum' => 'Tipe metode pembayaran harus CASH, BANK_TRANSFER, DEBIT_CARD, CREDIT_CARD, E_WALLET, atau OTHER.',
            'description.max' => 'Deskripsi maksimal 500 karakter.',
            'is_active.boolean' => 'Status aktif harus berupa boolean.',
            'card_number.prohibited' => 'Nomor kartu tidak boleh disimpan pada metode pembayaran.',
            'pin.prohibited' => 'PIN tidak boleh disimpan pada metode pembayaran.',
            'cvv.prohibited' => 'CVV tidak boleh disimpan pada metode pembayaran.',
            'password.prohibited' => 'Kata sandi tidak boleh disimpan pada metode pembayaran.',
        ];
    }
}
