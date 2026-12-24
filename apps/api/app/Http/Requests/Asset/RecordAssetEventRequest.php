<?php

namespace App\Http\Requests\Asset;

use App\Enums\AssetEventType;
use App\Http\Requests\Concerns\NormalizesInput;
use App\Http\Requests\Concerns\ReadsIdempotencyKey;
use App\Models\Asset;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordAssetEventRequest extends FormRequest
{
    use NormalizesInput, ReadsIdempotencyKey;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');
        $asset = $this->route('asset');

        return $user !== null
            && $workspace instanceof Workspace
            && $asset instanceof Asset
            && $user->can('recordEvent', $asset);
    }

    protected function prepareForValidation(): void
    {
        $this->prepareIdempotencyKey();
        $this->normalizeUpperEnum('event_type');
        $this->normalizeUpperEnum('adjustment_direction');
        $this->normalizeUpperEnum('acquisition_source');
        $this->normalizeNullableString('description');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['sometimes', 'required', 'string', 'max:150'],
            'event_type' => ['required', 'string', Rule::enum(AssetEventType::class)],
            'event_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'is_opening_balance' => ['nullable', 'boolean'],
            'adjustment_direction' => ['required_if:event_type,VALUE_ADJUSTMENT', 'nullable', 'string', Rule::in(['INCREASE', 'DECREASE'])],
            'acquisition_source' => ['nullable', 'string', Rule::in(['CASH_BANK', 'LIABILITY'])],
            'cash_bank_account_id' => ['nullable', 'uuid'],
            'liability_id' => ['nullable', 'uuid'],
            'counterpart_coa_id' => ['nullable', 'uuid'],
            'description' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'event_type.required' => 'Jenis peristiwa aset wajib dipilih.',
            'event_date.required' => 'Tanggal peristiwa wajib diisi.',
            'amount.required' => 'Nominal peristiwa wajib diisi.',
            'amount.gt' => 'Nominal peristiwa harus lebih besar dari nol.',
            'adjustment_direction.required_if' => 'Arah penyesuaian nilai (INCREASE/DECREASE) wajib dipilih.',
            'description.required' => 'Keterangan peristiwa wajib diisi.',
        ];
    }
}
