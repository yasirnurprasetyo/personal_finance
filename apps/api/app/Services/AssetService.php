<?php

namespace App\Services;

use App\Enums\AssetAuditEventType;
use App\Enums\AssetStatus;
use App\Http\Resources\AssetResource;
use App\Models\Asset;
use App\Models\User;
use App\Models\Workspace;
use App\Support\DecimalAmount;
use App\Support\HierarchyHelper;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AssetService
{
    public const IDEMPOTENCY_CREATE_ENDPOINT = 'assets.create';

    /** @var array<int, string> */
    public const DETAIL_RELATIONS = [
        'assetCoa',
        'relatedParty',
        'openingJournal',
        'creator',
    ];

    public function __construct(
        private readonly AssetValidationService $validationService,
        private readonly AssetEventService $assetEventService,
        private readonly AssetAuditService $auditService,
        private readonly IdempotencyService $idempotencyService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Asset>
     */
    public function list(Workspace $workspace, array $filters): LengthAwarePaginator
    {
        $query = Asset::query()
            ->forWorkspace($workspace)
            ->with(self::DETAIL_RELATIONS)
            ->withCount('events');

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            $like = '%'.HierarchyHelper::escapeLike(Str::lower($search)).'%';
            $query->where(function ($sub) use ($like): void {
                $sub->whereRaw('LOWER(asset_code) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(asset_category) LIKE ?', [$like])
                    ->orWhereRaw("LOWER(COALESCE(location, '')) LIKE ?", [$like]);
            });
        }

        if (isset($filters['status']) && is_string($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['asset_category']) && is_string($filters['asset_category']) && $filters['asset_category'] !== '') {
            $query->where('asset_category', $filters['asset_category']);
        }

        if (array_key_exists('is_historical', $filters) && $filters['is_historical'] !== null && $filters['is_historical'] !== '') {
            $query->where('is_historical', filter_var($filters['is_historical'], FILTER_VALIDATE_BOOLEAN));
        }

        if (isset($filters['asset_coa_id']) && is_string($filters['asset_coa_id']) && $filters['asset_coa_id'] !== '') {
            $query->where('asset_coa_id', $filters['asset_coa_id']);
        }

        $sortBy = isset($filters['sort_by']) && in_array($filters['sort_by'], [
            'created_at',
            'asset_code',
            'name',
            'acquisition_date',
            'current_value',
            'carrying_amount',
        ], true) ? (string) $filters['sort_by'] : 'created_at';

        $sortDirection = isset($filters['sort_direction']) && strtolower((string) $filters['sort_direction']) === 'asc'
            ? 'asc'
            : 'desc';

        $query->orderBy($sortBy, $sortDirection);
        if ($sortBy !== 'created_at') {
            $query->orderBy('created_at', $sortDirection);
        }

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 20;
        $perPage = max(1, min(100, $perPage));

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{status: int, payload: array<string, mixed>, replayed: bool}
     */
    public function create(
        Workspace $workspace,
        array $data,
        User $actor,
        ?string $idempotencyKey = null,
    ): array {
        $fingerprint = [
            'workspace_id' => $workspace->id,
            'data' => $data,
        ];

        $callback = function () use ($workspace, $data, $actor): array {
            $asset = $this->createWithinTransaction($workspace, $data, $actor);

            return [
                'status' => 201,
                'resource_type' => Asset::class,
                'resource_id' => $asset->id,
                'payload' => [
                    'message' => 'Data aset berhasil dibuat.',
                    'asset' => (new AssetResource($asset))->resolve(),
                ],
            ];
        };

        if ($idempotencyKey !== null) {
            return $this->idempotencyService->execute(
                workspaceId: $workspace->id,
                userId: $actor->id,
                endpoint: self::IDEMPOTENCY_CREATE_ENDPOINT,
                idempotencyKey: $idempotencyKey,
                requestFingerprint: $fingerprint,
                callback: $callback,
            );
        }

        $result = DB::transaction($callback);

        return [
            'status' => $result['status'],
            'payload' => $result['payload'],
            'replayed' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Workspace $workspace, Asset $asset, array $data, User $actor): Asset
    {
        if ($asset->workspace_id !== $workspace->id) {
            abort(404, 'Aset tidak ditemukan pada workspace ini.');
        }

        return DB::transaction(function () use ($workspace, $asset, $data, $actor): Asset {
            /** @var Asset $locked */
            $locked = Asset::query()
                ->where('id', $asset->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            $hasAccountingHistory = $locked->hasAccountingHistory();

            if (array_key_exists('asset_code', $data) && $data['asset_code'] !== $locked->asset_code) {
                $this->validationService->assertUniqueAssetCode($workspace->id, (string) $data['asset_code'], $locked->id);
                $locked->asset_code = (string) $data['asset_code'];
            }

            if (array_key_exists('asset_coa_id', $data) && $data['asset_coa_id'] !== $locked->asset_coa_id) {
                if ($hasAccountingHistory) {
                    throw ValidationException::withMessages([
                        'asset_coa_id' => ['Akun COA aset tidak dapat diubah setelah memiliki riwayat akuntansi.'],
                    ]);
                }
                $this->validationService->resolveActiveAssetCoa($workspace->id, (string) $data['asset_coa_id']);
                $locked->asset_coa_id = (string) $data['asset_coa_id'];
            }

            if (array_key_exists('related_party_id', $data)) {
                $party = $this->validationService->resolveRelatedParty($workspace->id, $data['related_party_id']);
                $locked->related_party_id = $party?->id;
            }

            if (array_key_exists('name', $data)) {
                $locked->name = (string) $data['name'];
            }
            if (array_key_exists('asset_category', $data)) {
                $locked->asset_category = (string) $data['asset_category'];
            }
            if (array_key_exists('description', $data)) {
                $locked->description = $data['description'];
            }
            if (array_key_exists('location', $data)) {
                $locked->location = $data['location'];
            }
            if (array_key_exists('notes', $data)) {
                $locked->notes = $data['notes'];
            }

            // Pembaruan current_value (estimasi pasar) dipisahkan secara tegas dan tidak
            // boleh memodifikasi carrying_amount maupun membuat jurnal revaluasi otomatis.
            if (array_key_exists('current_value', $data) && $data['current_value'] !== null) {
                $currentValue = DecimalAmount::parse($data['current_value']);
                if ($currentValue === null) {
                    throw ValidationException::withMessages([
                        'current_value' => ['Nilai estimasi saat ini tidak valid.'],
                    ]);
                }
                $locked->current_value = $currentValue;
            }

            if (array_key_exists('acquisition_cost', $data) && $data['acquisition_cost'] !== null) {
                $newCost = DecimalAmount::parse($data['acquisition_cost']);
                if ($newCost === null) {
                    throw ValidationException::withMessages([
                        'acquisition_cost' => ['Harga perolehan tidak valid.'],
                    ]);
                }
                if ($hasAccountingHistory && bccomp($newCost, (string) $locked->acquisition_cost, 2) !== 0) {
                    throw ValidationException::withMessages([
                        'acquisition_cost' => ['Harga perolehan aset yang sudah diposting tidak dapat diubah langsung; gunakan peristiwa penyesuaian atau pembalikan jurnal.'],
                    ]);
                }
                $locked->acquisition_cost = $newCost;
            }

            if (array_key_exists('acquisition_date', $data) && ! $hasAccountingHistory) {
                $locked->acquisition_date = $data['acquisition_date'];
            }
            if (array_key_exists('acquisition_method', $data) && ! $hasAccountingHistory) {
                $locked->acquisition_method = $data['acquisition_method'];
            }

            $locked->save();

            $this->auditService->record(
                workspaceId: $workspace->id,
                assetId: $locked->id,
                eventType: AssetAuditEventType::ASSET_UPDATED,
                actorId: $actor->id,
                metadata: [
                    'asset_code' => $locked->asset_code,
                    'current_value' => (string) $locked->current_value,
                    'carrying_amount' => (string) $locked->carrying_amount,
                ],
            );

            return $locked->load(self::DETAIL_RELATIONS)->loadCount('events');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createWithinTransaction(Workspace $workspace, array $data, User $actor): Asset
    {
        $assetCode = (string) $data['asset_code'];
        $this->validationService->assertUniqueAssetCode($workspace->id, $assetCode);

        $assetCoa = $this->validationService->resolveActiveAssetCoa($workspace->id, (string) $data['asset_coa_id']);
        $party = $this->validationService->resolveRelatedParty($workspace->id, $data['related_party_id'] ?? null);

        $registrationMode = strtoupper((string) ($data['registration_mode'] ?? 'HISTORICAL'));
        $acquisitionCost = DecimalAmount::parse($data['acquisition_cost'] ?? '0.00') ?? '0.00';
        $currentValue = DecimalAmount::parse($data['current_value'] ?? $acquisitionCost) ?? $acquisitionCost;

        $asset = Asset::query()->create([
            'workspace_id' => $workspace->id,
            'asset_code' => $assetCode,
            'name' => (string) $data['name'],
            'asset_category' => (string) $data['asset_category'],
            'description' => $data['description'] ?? null,
            'acquisition_date' => $data['acquisition_date'] ?? ($data['effective_date'] ?? null),
            'acquisition_cost' => $acquisitionCost,
            'current_value' => $currentValue,
            'carrying_amount' => '0.00',
            'asset_coa_id' => $assetCoa->id,
            'acquisition_method' => $data['acquisition_method'] ?? ($registrationMode === 'OPENING_BALANCE' ? 'OPENING_BALANCE' : null),
            'registration_mode' => $registrationMode,
            'is_historical' => true,
            'opening_journal_entry_id' => null,
            'location' => $data['location'] ?? null,
            'related_party_id' => $party?->id,
            'status' => AssetStatus::ACTIVE,
            'notes' => $data['notes'] ?? null,
            'created_by' => $actor->id,
        ]);

        $this->auditService->record(
            workspaceId: $workspace->id,
            assetId: $asset->id,
            eventType: AssetAuditEventType::ASSET_CREATED,
            actorId: $actor->id,
            metadata: [
                'asset_code' => $asset->asset_code,
                'name' => $asset->name,
                'registration_mode' => $registrationMode,
            ],
        );

        if (in_array($registrationMode, ['OPENING_BALANCE', 'ACQUISITION'], true)) {
            $eventData = [
                'amount' => $acquisitionCost,
                'event_date' => (string) ($data['effective_date'] ?? $data['acquisition_date'] ?? now()->format('Y-m-d')),
                'is_opening_balance' => $registrationMode === 'OPENING_BALANCE',
                'cash_bank_account_id' => $data['cash_bank_account_id'] ?? null,
                'liability_id' => $data['liability_id'] ?? null,
                'counterpart_coa_id' => $data['counterpart_coa_id'] ?? null,
                'acquisition_source' => $data['acquisition_source'] ?? null,
                'description' => $data['description'] ?? null,
            ];

            $this->assetEventService->recordAcquisitionWithinTransaction(
                workspace: $workspace,
                asset: $asset,
                data: $eventData,
                actor: $actor,
            );
        }

        return $asset->refresh()->load(self::DETAIL_RELATIONS)->loadCount('events');
    }
}
