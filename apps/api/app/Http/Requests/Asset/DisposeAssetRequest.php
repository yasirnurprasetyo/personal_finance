<?php

namespace App\Http\Requests\Asset;

use App\Http\Requests\Concerns\NormalizesInput;
use App\Http\Requests\Concerns\ReadsIdempotencyKey;
use App\Models\Asset;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;

class DisposeAssetRequest extends FormRequest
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
            && $user->can('dispose', $asset);
    }

    protected function prepareForValidation(): void
    {
        $this->prepareIdempotencyKey();
        $this->normalizeNullableString('description');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['sometimes', 'required', 'string', 'max:150'],
            'disposal_date' => ['required', 'date_format:Y-m-d'],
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
            'disposal_date.required' => 'Tanggal pelepasan aset wajib diisi.',
            'description.required' => 'Keterangan pelepasan aset wajib diisi.',
        ];
    }
}
