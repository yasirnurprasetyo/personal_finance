<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Enums\AssetAuditEventType;
use App\Enums\AssetEventType;
use App\Enums\AssetStatus;
use App\Enums\LiabilityAuditEventType;
use App\Enums\LiabilityEventType;
use App\Http\Resources\AssetEventResource;
use App\Http\Resources\AssetResource;
use App\Models\Asset;
use App\Models\AssetEvent;
use App\Models\LiabilityEvent;
use App\Models\User;
use App\Models\Workspace;
use App\Support\DecimalAmount;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class AssetEventService
{
    public const IDEMPOTENCY_EVENTS_ENDPOINT = 'assets.events';

    public const IDEMPOTENCY_DISPOSE_ENDPOINT = 'assets.dispose';

    /** @var array<int, string> */
    public const EVENT_RELATIONS = [
        'counterpartCoa',
        'cashBankAccount.linkedCoa',
        'liability',
        'journalEntry.lines.account',
        'creator',
    ];

    public function __construct(
        private readonly AssetValidationService $validationService,
        private readonly JournalEntryService $journalEntryService,
        private readonly JournalPostingService $journalPostingService,
        private readonly IdempotencyService $idempotencyService,
        private readonly AssetAuditService $assetAuditService,
        private readonly LiabilityAuditService $liabilityAuditService,
        private readonly AssetLiabilitySyncService $balanceSyncService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, AssetEvent>
     */
    public function listEvents(Workspace $workspace, Asset $asset, array $filters): LengthAwarePaginator
    {
        if ($asset->workspace_id !== $workspace->id) {
            abort(404, 'Aset tidak ditemukan pada workspace ini.');
        }

        $query = AssetEvent::query()
            ->forWorkspace($workspace)
            ->where('asset_id', $asset->id)
            ->with(self::EVENT_RELATIONS);

        if (isset($filters['event_type']) && is_string($filters['event_type']) && $filters['event_type'] !== '') {
            $query->where('event_type', $filters['event_type']);
        }

        $query->orderByDesc('event_date')->orderByDesc('created_at');

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 20;
        $perPage = max(1, min(100, $perPage));

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{status: int, payload: array<string, mixed>, replayed: bool}
     */
    public function recordEvent(
        Workspace $workspace,
        Asset $asset,
        array $data,
        User $actor,
        ?string $idempotencyKey = null,
    ): array {
        if ($asset->workspace_id !== $workspace->id) {
            abort(404, 'Aset tidak ditemukan pada workspace ini.');
        }

        $fingerprint = [
            'workspace_id' => $workspace->id,
            'asset_id' => $asset->id,
            'data' => $data,
        ];

        return $this->idempotencyService->execute(
            workspaceId: $workspace->id,
            userId: $actor->id,
            endpoint: self::IDEMPOTENCY_EVENTS_ENDPOINT,
            idempotencyKey: $idempotencyKey,
            requestFingerprint: $fingerprint,
            callback: function () use ($workspace, $asset, $data, $actor): array {
                /** @var Asset $lockedAsset */
                $lockedAsset = Asset::query()
                    ->where('id', $asset->id)
                    ->where('workspace_id', $workspace->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $eventType = AssetEventType::from((string) $data['event_type']);

                if ($lockedAsset->isDisposed()) {
                    throw ValidationException::withMessages([
                        'asset' => ['Aset yang sudah dilepas (DISPOSED) tidak dapat mencatat peristiwa perolehan atau penyesuaian baru.'],
                    ]);
                }

                $event = match ($eventType) {
                    AssetEventType::ACQUISITION => $this->recordAcquisitionWithinTransaction(
                        workspace: $workspace,
                        asset: $lockedAsset,
                        data: $data,
                        actor: $actor,
                    ),
                    AssetEventType::VALUE_ADJUSTMENT => $this->recordValueAdjustmentWithinTransaction(
                        workspace: $workspace,
                        asset: $lockedAsset,
                        data: $data,
                        actor: $actor,
                    ),
                    AssetEventType::DISPOSAL => throw ValidationException::withMessages([
                        'event_type' => ['Gunakan endpoint pelepasan aset (/dispose) untuk mencatat pelepasan aset.'],
                    ]),
                };

                $lockedAsset->refresh()->load(['assetCoa', 'relatedParty', 'openingJournal', 'creator']);

                return [
                    'status' => 201,
                    'resource_type' => AssetEvent::class,
                    'resource_id' => $event->id,
                    'payload' => [
                        'message' => 'Peristiwa aset berhasil dicatat dan diposting.',
                        'event' => (new AssetEventResource($event->load(self::EVENT_RELATIONS)))->resolve(),
                        'asset' => (new AssetResource($lockedAsset))->resolve(),
                    ],
                ];
            },
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{status: int, payload: array<string, mixed>, replayed: bool}
     */
    public function dispose(
        Workspace $workspace,
        Asset $asset,
        array $data,
        User $actor,
        ?string $idempotencyKey = null,
    ): array {
        if ($asset->workspace_id !== $workspace->id) {
            abort(404, 'Aset tidak ditemukan pada workspace ini.');
        }

        $fingerprint = [
            'workspace_id' => $workspace->id,
            'asset_id' => $asset->id,
            'data' => $data,
        ];

        return $this->idempotencyService->execute(
            workspaceId: $workspace->id,
            userId: $actor->id,
            endpoint: self::IDEMPOTENCY_DISPOSE_ENDPOINT,
            idempotencyKey: $idempotencyKey,
            requestFingerprint: $fingerprint,
            callback: function () use ($workspace, $asset, $data, $actor): array {
                /** @var Asset $lockedAsset */
                $lockedAsset = Asset::query()
                    ->where('id', $asset->id)
                    ->where('workspace_id', $workspace->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedAsset->isDisposed()) {
                    throw ValidationException::withMessages([
                        'asset' => ['Aset ini sudah berstatus DISPOSED.'],
                    ]);
                }

                $event = $this->disposeWithinTransaction(
                    workspace: $workspace,
                    asset: $lockedAsset,
                    data: $data,
                    actor: $actor,
                );

                $lockedAsset->refresh()->load(['assetCoa', 'relatedParty', 'openingJournal', 'creator']);

                return [
                    'status' => 200,
                    'resource_type' => AssetEvent::class,
                    'resource_id' => $event->id,
                    'payload' => [
                        'message' => 'Aset berhasil dilepas dan riwayatnya tetap dipertahankan.',
                        'event' => (new AssetEventResource($event->load(self::EVENT_RELATIONS)))->resolve(),
                        'asset' => (new AssetResource($lockedAsset))->resolve(),
                    ],
                ];
            },
        );
    }

    /**
     * Eksekusi perolehan / pengakuan saldo awal aset di dalam DB::transaction aktif.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordAcquisitionWithinTransaction(
        Workspace $workspace,
        Asset $asset,
        array $data,
        User $actor,
    ): AssetEvent {
        $isOpeningBalance = (bool) ($data['is_opening_balance'] ?? false);

        if ($isOpeningBalance && $asset->opening_journal_entry_id !== null) {
            throw ValidationException::withMessages([
                'asset' => ['Saldo awal aset ini sudah pernah diakui dan tidak dapat diakui ulang.'],
            ]);
        }

        $amount = DecimalAmount::parse($data['amount'] ?? null);
        if ($amount === null || ! DecimalAmount::isPositive($amount)) {
            throw ValidationException::withMessages([
                'amount' => ['Nominal perolehan atau saldo awal aset harus lebih besar dari nol.'],
            ]);
        }

        $assetCoa = $this->validationService->resolveActiveAssetCoa($workspace->id, $asset->asset_coa_id);
        $eventDate = (string) ($data['event_date'] ?? $data['effective_date'] ?? $data['acquisition_date'] ?? now()->format('Y-m-d'));

        $cashBankAccountId = isset($data['cash_bank_account_id']) && is_string($data['cash_bank_account_id']) && $data['cash_bank_account_id'] !== ''
            ? $data['cash_bank_account_id']
            : null;
        $liabilityId = isset($data['liability_id']) && is_string($data['liability_id']) && $data['liability_id'] !== ''
            ? $data['liability_id']
            : null;
        $counterpartCoaId = isset($data['counterpart_coa_id']) && is_string($data['counterpart_coa_id']) && $data['counterpart_coa_id'] !== ''
            ? $data['counterpart_coa_id']
            : null;

        $linkedLiability = null;

        if ($cashBankAccountId !== null) {
            $cashBank = $this->validationService->resolveActiveCashBank($workspace->id, $cashBankAccountId);
            $creditCoaId = $cashBank->linked_coa_id;
        } elseif ($liabilityId !== null) {
            $linkedLiability = $this->validationService->resolveActiveLiability($workspace->id, $liabilityId);
            $creditCoaId = $linkedLiability->liability_coa_id;
        } elseif ($counterpartCoaId !== null) {
            $expectedType = ($data['acquisition_source'] ?? null) === 'LIABILITY'
                ? AccountType::LIABILITY
                : null;
            $counterpart = $this->validationService->resolveActiveCoa($workspace->id, $counterpartCoaId, $expectedType);
            $creditCoaId = $counterpart->id;
        } else {
            throw ValidationException::withMessages([
                'counterpart_coa_id' => ['Akun lawan, Kas & Bank, atau Kewajiban wajib ditentukan untuk mencatat jurnal perolehan aset.'],
            ]);
        }

        if ($creditCoaId === $assetCoa->id) {
            throw ValidationException::withMessages([
                'counterpart_coa_id' => ['Akun COA lawan tidak boleh sama dengan akun COA aset.'],
            ]);
        }

        $description = isset($data['description']) && trim((string) $data['description']) !== ''
            ? trim((string) $data['description'])
            : ($isOpeningBalance
                ? "Pengakuan saldo awal aset {$asset->asset_code} ({$asset->name})"
                : "Perolehan aset {$asset->asset_code} ({$asset->name})");

        $journalDraft = $this->journalEntryService->createDraftWithinTransaction(
            workspace: $workspace,
            data: [
                'journal_date' => $eventDate,
                'description' => $description,
                'reference_number' => $asset->asset_code,
                'lines' => [
                    [
                        'account_id' => $assetCoa->id,
                        'description' => $description,
                        'debit' => $amount,
                        'credit' => '0.00',
                    ],
                    [
                        'account_id' => $creditCoaId,
                        'description' => $description,
                        'debit' => '0.00',
                        'credit' => $amount,
                    ],
                ],
            ],
            actor: $actor,
        );

        $postedJournal = $this->journalPostingService->postWithinTransaction($workspace, $journalDraft, $actor);

        $event = AssetEvent::query()->create([
            'workspace_id' => $workspace->id,
            'asset_id' => $asset->id,
            'event_type' => AssetEventType::ACQUISITION,
            'event_date' => $eventDate,
            'amount' => $amount,
            'counterpart_coa_id' => $creditCoaId,
            'cash_bank_account_id' => $cashBankAccountId,
            'liability_id' => $linkedLiability?->id,
            'journal_entry_id' => $postedJournal->id,
            'is_opening_balance' => $isOpeningBalance,
            'description' => $description,
            'created_by' => $actor->id,
        ]);

        // Sinkronkan saldo kewajiban jika perolehan aset dibiayai melalui entitas Liability terkait
        // menggunakan satu jurnal gabungan yang sama (tanpa membuat jurnal ganda).
        if ($linkedLiability !== null) {
            $liabEventType = $linkedLiability->is_historical
                ? LiabilityEventType::INITIAL_RECOGNITION
                : LiabilityEventType::LIABILITY_ADJUSTMENT;

            LiabilityEvent::query()->create([
                'workspace_id' => $workspace->id,
                'liability_id' => $linkedLiability->id,
                'event_type' => $liabEventType,
                'event_date' => $eventDate,
                'amount' => $amount,
                'principal_amount' => $amount,
                'interest_amount' => '0.00',
                'counterpart_coa_id' => $assetCoa->id,
                'journal_entry_id' => $postedJournal->id,
                'is_opening_balance' => false,
                'adjustment_direction' => $liabEventType === LiabilityEventType::LIABILITY_ADJUSTMENT ? 'INCREASE' : null,
                'description' => "Pembiayaan perolehan aset {$asset->asset_code} ({$asset->name})",
                'created_by' => $actor->id,
            ]);

            $linkedLiability->is_historical = false;
            if (DecimalAmount::isZero((string) $linkedLiability->initial_amount)) {
                $linkedLiability->initial_amount = $amount;
            }
            $linkedLiability->save();
            $this->balanceSyncService->syncLiabilityBalances($linkedLiability);

            $this->liabilityAuditService->record(
                workspaceId: $workspace->id,
                liabilityId: $linkedLiability->id,
                eventType: $liabEventType === LiabilityEventType::INITIAL_RECOGNITION
                    ? LiabilityAuditEventType::LIABILITY_RECOGNIZED
                    : LiabilityAuditEventType::LIABILITY_ADJUSTED,
                actorId: $actor->id,
                metadata: [
                    'liability_code' => $linkedLiability->liability_code,
                    'asset_id' => $asset->id,
                    'journal_entry_id' => $postedJournal->id,
                    'journal_number' => $postedJournal->journal_number,
                    'amount' => $amount,
                ],
            );
        }

        if ($isOpeningBalance) {
            $asset->opening_journal_entry_id = $postedJournal->id;
            if ($asset->registration_mode === 'HISTORICAL') {
                $asset->registration_mode = 'OPENING_BALANCE';
            }
        } elseif ($asset->registration_mode === 'HISTORICAL') {
            $asset->registration_mode = 'ACQUISITION';
        }

        $asset->is_historical = false;
        if ($asset->acquisition_date === null) {
            $asset->acquisition_date = $eventDate;
        }
        if (DecimalAmount::isZero((string) $asset->acquisition_cost)) {
            $asset->acquisition_cost = $amount;
        }
        if (DecimalAmount::isZero((string) $asset->current_value)) {
            $asset->current_value = $amount;
        }
        $asset->save();
        $this->balanceSyncService->syncAssetCarryingAmount($asset);

        $this->assetAuditService->record(
            workspaceId: $workspace->id,
            assetId: $asset->id,
            eventType: AssetAuditEventType::ASSET_ACQUIRED,
            actorId: $actor->id,
            metadata: [
                'asset_code' => $asset->asset_code,
                'event_id' => $event->id,
                'journal_entry_id' => $postedJournal->id,
                'journal_number' => $postedJournal->journal_number,
                'amount' => $amount,
                'is_opening_balance' => $isOpeningBalance,
            ],
        );

        Log::info('asset.acquired', [
            'workspace_id' => $workspace->id,
            'asset_id' => $asset->id,
            'event_id' => $event->id,
            'journal_entry_id' => $postedJournal->id,
            'amount' => $amount,
            'actor_user_id' => $actor->id,
        ]);

        return $event;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function recordValueAdjustmentWithinTransaction(
        Workspace $workspace,
        Asset $asset,
        array $data,
        User $actor,
    ): AssetEvent {
        $amount = DecimalAmount::parse($data['amount'] ?? null);
        if ($amount === null || ! DecimalAmount::isPositive($amount)) {
            throw ValidationException::withMessages([
                'amount' => ['Nominal penyesuaian nilai aset harus lebih besar dari nol.'],
            ]);
        }

        $direction = strtoupper((string) ($data['adjustment_direction'] ?? ''));
        if (! in_array($direction, ['INCREASE', 'DECREASE'], true)) {
            throw ValidationException::withMessages([
                'adjustment_direction' => ['Arah penyesuaian harus INCREASE atau DECREASE.'],
            ]);
        }

        if ($direction === 'DECREASE' && bccomp($amount, (string) $asset->carrying_amount, 2) === 1) {
            throw ValidationException::withMessages([
                'amount' => ['Penurunan nilai tercatat tidak boleh melebihi nilai tercatat akuntansi aset saat ini.'],
            ]);
        }

        $counterpartCoaId = isset($data['counterpart_coa_id']) ? (string) $data['counterpart_coa_id'] : '';
        if ($counterpartCoaId === '') {
            throw ValidationException::withMessages([
                'counterpart_coa_id' => ['Akun COA lawan wajib dipilih untuk penyesuaian nilai akuntansi aset.'],
            ]);
        }

        $assetCoa = $this->validationService->resolveActiveAssetCoa($workspace->id, $asset->asset_coa_id);
        $counterpartCoa = $this->validationService->resolveActiveCoa($workspace->id, $counterpartCoaId);

        if ($counterpartCoa->id === $assetCoa->id) {
            throw ValidationException::withMessages([
                'counterpart_coa_id' => ['Akun COA lawan tidak boleh sama dengan akun COA aset.'],
            ]);
        }

        $eventDate = (string) $data['event_date'];
        $description = trim((string) $data['description']);

        $lines = $direction === 'INCREASE'
            ? [
                ['account_id' => $assetCoa->id, 'description' => $description, 'debit' => $amount, 'credit' => '0.00'],
                ['account_id' => $counterpartCoa->id, 'description' => $description, 'debit' => '0.00', 'credit' => $amount],
            ]
            : [
                ['account_id' => $counterpartCoa->id, 'description' => $description, 'debit' => $amount, 'credit' => '0.00'],
                ['account_id' => $assetCoa->id, 'description' => $description, 'debit' => '0.00', 'credit' => $amount],
            ];

        $journalDraft = $this->journalEntryService->createDraftWithinTransaction(
            workspace: $workspace,
            data: [
                'journal_date' => $eventDate,
                'description' => "Penyesuaian nilai aset {$asset->asset_code}: {$description}",
                'reference_number' => $asset->asset_code,
                'lines' => $lines,
            ],
            actor: $actor,
        );

        $postedJournal = $this->journalPostingService->postWithinTransaction($workspace, $journalDraft, $actor);

        $event = AssetEvent::query()->create([
            'workspace_id' => $workspace->id,
            'asset_id' => $asset->id,
            'event_type' => AssetEventType::VALUE_ADJUSTMENT,
            'event_date' => $eventDate,
            'amount' => $amount,
            'counterpart_coa_id' => $counterpartCoa->id,
            'journal_entry_id' => $postedJournal->id,
            'is_opening_balance' => false,
            'adjustment_direction' => $direction,
            'description' => $description,
            'created_by' => $actor->id,
        ]);

        $asset->is_historical = false;
        $asset->save();
        $this->balanceSyncService->syncAssetCarryingAmount($asset);

        $this->assetAuditService->record(
            workspaceId: $workspace->id,
            assetId: $asset->id,
            eventType: AssetAuditEventType::ASSET_VALUE_ADJUSTED,
            actorId: $actor->id,
            metadata: [
                'asset_code' => $asset->asset_code,
                'event_id' => $event->id,
                'direction' => $direction,
                'amount' => $amount,
                'carrying_amount' => (string) $asset->carrying_amount,
                'journal_entry_id' => $postedJournal->id,
                'journal_number' => $postedJournal->journal_number,
            ],
        );

        return $event;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function disposeWithinTransaction(
        Workspace $workspace,
        Asset $asset,
        array $data,
        User $actor,
    ): AssetEvent {
        $disposalDate = (string) $data['disposal_date'];
        $description = trim((string) $data['description']);
        $carryingAmount = (string) $asset->carrying_amount;
        $counterpartCoaId = isset($data['counterpart_coa_id']) && is_string($data['counterpart_coa_id']) && $data['counterpart_coa_id'] !== ''
            ? $data['counterpart_coa_id']
            : null;

        $postedJournal = null;

        if (DecimalAmount::isPositive($carryingAmount)) {
            if ($counterpartCoaId === null) {
                throw ValidationException::withMessages([
                    'counterpart_coa_id' => ['Akun COA lawan wajib diisi untuk menghapusbukukan nilai tercatat akuntansi aset saat pelepasan.'],
                ]);
            }

            $assetCoa = $this->validationService->resolveActiveAssetCoa($workspace->id, $asset->asset_coa_id);
            $counterpartCoa = $this->validationService->resolveActiveCoa($workspace->id, $counterpartCoaId);

            if ($counterpartCoa->id === $assetCoa->id) {
                throw ValidationException::withMessages([
                    'counterpart_coa_id' => ['Akun COA lawan pelepasan tidak boleh sama dengan akun COA aset.'],
                ]);
            }

            $journalDraft = $this->journalEntryService->createDraftWithinTransaction(
                workspace: $workspace,
                data: [
                    'journal_date' => $disposalDate,
                    'description' => "Pelepasan aset {$asset->asset_code} ({$asset->name}): {$description}",
                    'reference_number' => $asset->asset_code,
                    'lines' => [
                        [
                            'account_id' => $counterpartCoa->id,
                            'description' => $description,
                            'debit' => $carryingAmount,
                            'credit' => '0.00',
                        ],
                        [
                            'account_id' => $assetCoa->id,
                            'description' => $description,
                            'debit' => '0.00',
                            'credit' => $carryingAmount,
                        ],
                    ],
                ],
                actor: $actor,
            );

            $postedJournal = $this->journalPostingService->postWithinTransaction($workspace, $journalDraft, $actor);
        }

        $event = AssetEvent::query()->create([
            'workspace_id' => $workspace->id,
            'asset_id' => $asset->id,
            'event_type' => AssetEventType::DISPOSAL,
            'event_date' => $disposalDate,
            'amount' => $carryingAmount,
            'counterpart_coa_id' => $counterpartCoaId,
            'journal_entry_id' => $postedJournal?->id,
            'is_opening_balance' => false,
            'description' => $description,
            'created_by' => $actor->id,
        ]);

        $asset->status = AssetStatus::DISPOSED;
        $asset->disposed_at = $disposalDate;
        $asset->disposal_notes = $description;
        $asset->save();
        if ($postedJournal !== null) {
            $this->balanceSyncService->syncAssetCarryingAmount($asset);
        }

        $this->assetAuditService->record(
            workspaceId: $workspace->id,
            assetId: $asset->id,
            eventType: AssetAuditEventType::ASSET_DISPOSED,
            actorId: $actor->id,
            metadata: [
                'asset_code' => $asset->asset_code,
                'event_id' => $event->id,
                'disposal_date' => $disposalDate,
                'derecognized_amount' => $carryingAmount,
                'journal_entry_id' => $postedJournal?->id,
                'journal_number' => $postedJournal?->journal_number,
            ],
        );

        return $event;
    }
}
