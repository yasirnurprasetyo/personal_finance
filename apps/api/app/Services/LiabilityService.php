<?php

namespace App\Services;

use App\Enums\LiabilityAuditEventType;
use App\Enums\LiabilityStatus;
use App\Http\Resources\LiabilityResource;
use App\Models\Liability;
use App\Models\User;
use App\Models\Workspace;
use App\Support\DecimalAmount;
use App\Support\HierarchyHelper;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LiabilityService
{
    public const IDEMPOTENCY_CREATE_ENDPOINT = 'liabilities.create';

    /** @var array<int, string> */
    public const DETAIL_RELATIONS = [
        'liabilityCoa',
        'relatedParty',
        'openingJournal',
        'creator',
    ];

    public function __construct(
        private readonly LiabilityValidationService $validationService,
        private readonly LiabilityEventService $eventService,
        private readonly LiabilityAuditService $auditService,
        private readonly IdempotencyService $idempotencyService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Liability>
     */
    public function list(Workspace $workspace, array $filters): LengthAwarePaginator
    {
        $query = Liability::query()
            ->forWorkspace($workspace)
            ->with(self::DETAIL_RELATIONS)
            ->withCount('events');

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            $like = '%'.HierarchyHelper::escapeLike(Str::lower($search)).'%';
            $query->where(function ($sub) use ($like): void {
                $sub->whereRaw('LOWER(liability_code) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(liability_type) LIKE ?', [$like])
                    ->orWhereRaw("LOWER(COALESCE(creditor_name, '')) LIKE ?", [$like]);
            });
        }

        if (isset($filters['status']) && is_string($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['liability_type']) && is_string($filters['liability_type']) && $filters['liability_type'] !== '') {
            $query->where('liability_type', $filters['liability_type']);
        }

        if (array_key_exists('is_historical', $filters) && $filters['is_historical'] !== null && $filters['is_historical'] !== '') {
            $query->where('is_historical', filter_var($filters['is_historical'], FILTER_VALIDATE_BOOLEAN));
        }

        if (isset($filters['liability_coa_id']) && is_string($filters['liability_coa_id']) && $filters['liability_coa_id'] !== '') {
            $query->where('liability_coa_id', $filters['liability_coa_id']);
        }

        $sortBy = isset($filters['sort_by']) && in_array($filters['sort_by'], [
            'created_at',
            'liability_code',
            'name',
            'start_date',
            'due_date',
            'initial_amount',
            'outstanding_amount',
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
            $liability = $this->createWithinTransaction($workspace, $data, $actor);

            return [
                'status' => 201,
                'resource_type' => Liability::class,
                'resource_id' => $liability->id,
                'payload' => [
                    'message' => 'Data kewajiban berhasil dibuat.',
                    'liability' => (new LiabilityResource($liability))->resolve(),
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
    public function update(Workspace $workspace, Liability $liability, array $data, User $actor): Liability
    {
        if ($liability->workspace_id !== $workspace->id) {
            abort(404, 'Kewajiban tidak ditemukan pada workspace ini.');
        }

        return DB::transaction(function () use ($workspace, $liability, $data, $actor): Liability {
            /** @var Liability $locked */
            $locked = Liability::query()
                ->where('id', $liability->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            $hasAccountingHistory = $locked->hasAccountingHistory();

            if (array_key_exists('liability_code', $data) && $data['liability_code'] !== $locked->liability_code) {
                $this->validationService->assertUniqueLiabilityCode($workspace->id, (string) $data['liability_code'], $locked->id);
                $locked->liability_code = (string) $data['liability_code'];
            }

            if (array_key_exists('liability_coa_id', $data) && $data['liability_coa_id'] !== $locked->liability_coa_id) {
                if ($hasAccountingHistory) {
                    throw ValidationException::withMessages([
                        'liability_coa_id' => ['Akun COA kewajiban tidak dapat diubah setelah memiliki riwayat akuntansi.'],
                    ]);
                }
                $this->validationService->resolveActiveLiabilityCoa($workspace->id, (string) $data['liability_coa_id']);
                $locked->liability_coa_id = (string) $data['liability_coa_id'];
            }

            if (array_key_exists('related_party_id', $data)) {
                $party = $this->validationService->resolveRelatedParty($workspace->id, $data['related_party_id']);
                $locked->related_party_id = $party?->id;
            }

            if (array_key_exists('name', $data)) {
                $locked->name = (string) $data['name'];
            }
            if (array_key_exists('liability_type', $data)) {
                $locked->liability_type = (string) $data['liability_type'];
            }
            if (array_key_exists('creditor_name', $data)) {
                $locked->creditor_name = $data['creditor_name'];
            }
            if (array_key_exists('due_date', $data)) {
                $locked->due_date = $data['due_date'];
            }
            if (array_key_exists('interest_rate', $data)) {
                $locked->interest_rate = $data['interest_rate'];
            }
            if (array_key_exists('description', $data)) {
                $locked->description = $data['description'];
            }

            if (array_key_exists('initial_amount', $data) && $data['initial_amount'] !== null) {
                $newInitial = DecimalAmount::parse($data['initial_amount']);
                if ($newInitial === null) {
                    throw ValidationException::withMessages([
                        'initial_amount' => ['Nominal awal kewajiban tidak valid.'],
                    ]);
                }
                if ($hasAccountingHistory && bccomp($newInitial, (string) $locked->initial_amount, 2) !== 0) {
                    throw ValidationException::withMessages([
                        'initial_amount' => ['Nominal awal kewajiban yang sudah diakui secara akuntansi tidak dapat diubah langsung.'],
                    ]);
                }
                $locked->initial_amount = $newInitial;
            }

            if (array_key_exists('start_date', $data) && ! $hasAccountingHistory) {
                $locked->start_date = $data['start_date'];
            }

            $locked->save();

            $this->auditService->record(
                workspaceId: $workspace->id,
                liabilityId: $locked->id,
                eventType: LiabilityAuditEventType::LIABILITY_UPDATED,
                actorId: $actor->id,
                metadata: [
                    'liability_code' => $locked->liability_code,
                    'outstanding_amount' => (string) $locked->outstanding_amount,
                ],
            );

            return $locked->load(self::DETAIL_RELATIONS)->loadCount('events');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createWithinTransaction(Workspace $workspace, array $data, User $actor): Liability
    {
        $code = (string) $data['liability_code'];
        $this->validationService->assertUniqueLiabilityCode($workspace->id, $code);

        $liabilityCoa = $this->validationService->resolveActiveLiabilityCoa($workspace->id, (string) $data['liability_coa_id']);
        $party = $this->validationService->resolveRelatedParty($workspace->id, $data['related_party_id'] ?? null);

        $registrationMode = strtoupper((string) ($data['registration_mode'] ?? 'HISTORICAL'));
        $initialAmount = DecimalAmount::parse($data['initial_amount'] ?? '0.00') ?? '0.00';

        $liability = Liability::query()->create([
            'workspace_id' => $workspace->id,
            'liability_code' => $code,
            'name' => (string) $data['name'],
            'liability_type' => (string) $data['liability_type'],
            'creditor_name' => $data['creditor_name'] ?? null,
            'related_party_id' => $party?->id,
            'liability_coa_id' => $liabilityCoa->id,
            'initial_amount' => $initialAmount,
            'outstanding_amount' => '0.00',
            'start_date' => $data['start_date'] ?? ($data['effective_date'] ?? null),
            'due_date' => $data['due_date'] ?? null,
            'interest_rate' => $data['interest_rate'] ?? null,
            'description' => $data['description'] ?? null,
            'registration_mode' => $registrationMode,
            'is_historical' => true,
            'opening_journal_entry_id' => null,
            'status' => LiabilityStatus::ACTIVE,
            'created_by' => $actor->id,
        ]);

        $this->auditService->record(
            workspaceId: $workspace->id,
            liabilityId: $liability->id,
            eventType: LiabilityAuditEventType::LIABILITY_CREATED,
            actorId: $actor->id,
            metadata: [
                'liability_code' => $liability->liability_code,
                'name' => $liability->name,
                'registration_mode' => $registrationMode,
            ],
        );

        if (in_array($registrationMode, ['OPENING_BALANCE', 'RECOGNITION'], true)) {
            $eventData = [
                'amount' => $initialAmount,
                'event_date' => (string) ($data['effective_date'] ?? $data['start_date'] ?? now()->format('Y-m-d')),
                'is_opening_balance' => $registrationMode === 'OPENING_BALANCE',
                'cash_bank_account_id' => $data['cash_bank_account_id'] ?? null,
                'counterpart_coa_id' => $data['counterpart_coa_id'] ?? null,
                'description' => $data['description'] ?? null,
            ];

            $this->eventService->recordInitialRecognitionWithinTransaction(
                workspace: $workspace,
                liability: $liability,
                data: $eventData,
                actor: $actor,
            );
        }

        return $liability->refresh()->load(self::DETAIL_RELATIONS)->loadCount('events');
    }
}
