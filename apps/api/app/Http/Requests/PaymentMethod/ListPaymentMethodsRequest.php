<?php

namespace App\Http\Requests\PaymentMethod;

use App\Enums\PaymentMethodType;
use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\PaymentMethod;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListPaymentMethodsRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user !== null
            && $workspace instanceof Workspace
            && $user->can('viewAny', [PaymentMethod::class, $workspace]);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeNullableString('search');
        $this->normalizeUpperEnum('method_type');
        $this->normalizeBooleanInput('is_active');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:120'],
            'method_type' => ['nullable', 'string', Rule::enum(PaymentMethodType::class)],
            'is_active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'method_type.Illuminate\Validation\Rules\Enum' => 'Tipe metode pembayaran harus CASH, BANK_TRANSFER, DEBIT_CARD, CREDIT_CARD, E_WALLET, atau OTHER.',
            'is_active.boolean' => 'Filter status aktif harus berupa boolean.',
            'per_page.integer' => 'Jumlah data per halaman harus berupa angka.',
            'per_page.min' => 'Jumlah data per halaman minimal 1.',
            'per_page.max' => 'Jumlah data per halaman maksimal 100.',
        ];
    }
}
