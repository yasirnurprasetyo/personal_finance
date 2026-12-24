<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Enums\LiabilityAuditEventType;
use App\Enums\LiabilityEventType;
use App\Http\Resources\LiabilityEventResource;
use App\Http\Resources\LiabilityResource;
use App\Models\Liability;
use App\Models\LiabilityEvent;
use App\Models\User;
use App\Models\Workspace;
use App\Support\DecimalAmount;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class LiabilityEventService
{
    public const IDEMPOTENCY_EVENTS_ENDPOINT = 'liabilities.events';

    public const IDEMPOTENCY_REPAYMENTS_ENDPOINT = 'liabilities.repayments';

    /** @var array<int, string> */
    public const EVENT_RELATIONS = [
        'counterpartCoa',
        'cashBankAccount.linkedCoa',
        'interestExpenseCoa',
        'journalEntry.lines.account',
        'creator',
    ];

    public function __construct(
        private readonly LiabilityValidationService $validationService,
        private readonly JournalEntryService $journalEntryService,
        private readonly JournalPostingService $journalPostingService,
        private readonly IdempotencyService $idempotencyService,
        private readonly LiabilityAuditService $auditService,
        private readonly AssetLiabilitySyncService $balanceSyncService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, LiabilityEvent>
     */
    public function listEvents(Workspace $workspace, Liability $liability, array $filters): LengthAwarePaginator
    {
        if ($liability->workspace_id !== $workspace->id) {
            abort(404, 'Kewajiban tidak ditemukan pada workspace ini.');
        }

        $query = LiabilityEvent::query()
            ->forWorkspace($workspace)
            ->where('liability_id', $liability->id)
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
        Liability $liability,
        array $data,
        User $actor,
        ?string $idempotencyKey = null,
    ): array {
        if ($liability->workspace_id !== $workspace->id) {
            abort(404, 'Kewajiban tidak ditemukan pada workspace ini.');
        }

        $fingerprint = [
            'workspace_id' => $workspace->id,
            'liability_id' => $liability->id,
            'data' => $data,
        ];

        return $this->idempotencyService->execute(
            workspaceId: $workspace->id,
            userId: $actor->id,
            endpoint: self::IDEMPOTENCY_EVENTS_ENDPOINT,
            idempotencyKey: $idempotencyKey,
            requestFingerprint: $fingerprint,
            callback: function () use ($workspace, $liability, $data, $actor): array {
                /** @var Liability $locked */
                $locked = Liability::query()
                    ->where('id', $liability->id)
                    ->where('workspace_id', $workspace->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $eventType = LiabilityEventType::from((string) $data['event_type']);

                $event = match ($eventType) {
                    LiabilityEventType::INITIAL_RECOGNITION => $this->recordInitialRecognitionWithinTransaction(
                        workspace: $workspace,
                        liability: $locked,
                        data: $data,
                        actor: $actor,
                    ),
                    LiabilityEventType::REPAYMENT => $this->recordRepaymentWithinTransaction(
                        workspace: $workspace,
                        liability: $locked,
                        data: $data,
                        actor: $actor,
                    ),
                    LiabilityEventType::LIABILITY_ADJUSTMENT => $this->recordAdjustmentWithinTransaction(
                        workspace: $workspace,
                        liability: $locked,
                        data: $data,
                        actor: $actor,
                    ),
                };

                $locked->refresh()->load(['liabilityCoa', 'relatedParty', 'openingJournal', 'creator']);

                return [
                    'status' => 201,
                    'resource_type' => LiabilityEvent::class,
                    'resource_id' => $event->id,
                    'payload' => [
                        'message' => 'Peristiwa kewajiban berhasil dicatat dan diposting.',
                        'event' => (new LiabilityEventResource($event->load(self::EVENT_RELATIONS)))->resolve(),
                        'liability' => (new LiabilityResource($locked))->resolve(),
                    ],
                ];
            },
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{status: int, payload: array<string, mixed>, replayed: bool}
     */
    public function repay(
        Workspace $workspace,
        Liability $liability,
        array $data,
        User $actor,
        ?string $idempotencyKey = null,
    ): array {
        if ($liability->workspace_id !== $workspace->id) {
            abort(404, 'Kewajiban tidak ditemukan pada workspace ini.');
        }

        $fingerprint = [
            'workspace_id' => $workspace->id,
            'liability_id' => $liability->id,
            'data' => $data,
        ];

        return $this->idempotencyService->execute(
            workspaceId: $workspace->id,
            userId: $actor->id,
            endpoint: self::IDEMPOTENCY_REPAYMENTS_ENDPOINT,
            idempotencyKey: $idempotencyKey,
            requestFingerprint: $fingerprint,
            callback: function () use ($workspace, $liability, $data, $actor): array {
                /** @var Liability $locked */
                $locked = Liability::query()
                    ->where('id', $liability->id)
                    ->where('workspace_id', $workspace->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $event = $this->recordRepaymentWithinTransaction(
                    workspace: $workspace,
                    liability: $locked,
                    data: $data,
                    actor: $actor,
                );

                $locked->refresh()->load(['liabilityCoa', 'relatedParty', 'openingJournal', 'creator']);

                return [
                    'status' => 201,
                    'resource_type' => LiabilityEvent::class,
                    'resource_id' => $event->id,
                    'payload' => [
                        'message' => 'Pembayaran kewajiban berhasil dicatat dan diposting.',
                        'event' => (new LiabilityEventResource($event->load(self::EVENT_RELATIONS)))->resolve(),
                        'liability' => (new LiabilityResource($locked))->resolve(),
                    ],
                ];
            },
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordInitialRecognitionWithinTransaction(
        Workspace $workspace,
        Liability $liability,
        array $data,
        User $actor,
    ): LiabilityEvent {
        $isOpeningBalance = (bool) ($data['is_opening_balance'] ?? false);

        if ($liability->opening_journal_entry_id !== null || $liability->events()->where('event_type', LiabilityEventType::INITIAL_RECOGNITION->value)->exists()) {
            throw ValidationException::withMessages([
                'liability' => ['Pengakuan awal atau saldo awal kewajiban ini sudah pernah dicatat.'],
            ]);
        }

        $amount = DecimalAmount::parse($data['amount'] ?? null);
        if ($amount === null || ! DecimalAmount::isPositive($amount)) {
            throw ValidationException::withMessages([
                'amount' => ['Nominal pengakuan kewajiban harus lebih besar dari nol.'],
            ]);
        }

        $liabilityCoa = $this->validationService->resolveActiveLiabilityCoa($workspace->id, $liability->liability_coa_id);
        $eventDate = (string) ($data['event_date'] ?? $data['effective_date'] ?? $data['start_date'] ?? now()->format('Y-m-d'));

        $cashBankAccountId = isset($data['cash_bank_account_id']) && is_string($data['cash_bank_account_id']) && $data['cash_bank_account_id'] !== ''
            ? $data['cash_bank_account_id']
            : null;
        $counterpartCoaId = isset($data['counterpart_coa_id']) && is_string($data['counterpart_coa_id']) && $data['counterpart_coa_id'] !== ''
            ? $data['counterpart_coa_id']
            : null;

        if ($cashBankAccountId !== null) {
            $cashBank = $this->validationService->resolveActiveCashBank($workspace->id, $cashBankAccountId);
            $debitCoaId = $cashBank->linked_coa_id;
        } elseif ($counterpartCoaId !== null) {
            $counterpart = $this->validationService->resolveActiveCoa($workspace->id, $counterpartCoaId);
            $debitCoaId = $counterpart->id;
        } else {
            throw ValidationException::withMessages([
                'counterpart_coa_id' => ['Akun COA lawan (Kas/Bank, Aset, Beban, atau Ekuitas Saldo Awal) wajib dipilih.'],
            ]);
        }

        if ($debitCoaId === $liabilityCoa->id) {
            throw ValidationException::withMessages([
                'counterpart_coa_id' => ['Akun COA lawan tidak boleh sama dengan akun COA kewajiban.'],
            ]);
        }

        $description = isset($data['description']) && trim((string) $data['description']) !== ''
            ? trim((string) $data['description'])
            : ($isOpeningBalance
                ? "Pengakuan saldo awal kewajiban {$liability->liability_code} ({$liability->name})"
                : "Pengakuan kewajiban {$liability->liability_code} ({$liability->name})");

        $journalDraft = $this->journalEntryService->createDraftWithinTransaction(
            workspace: $workspace,
            data: [
                'journal_date' => $eventDate,
                'description' => $description,
                'reference_number' => $liability->liability_code,
                'lines' => [
                    [
                        'account_id' => $debitCoaId,
                        'description' => $description,
                        'debit' => $amount,
                        'credit' => '0.00',
                    ],
                    [
                        'account_id' => $liabilityCoa->id,
                        'description' => $description,
                        'debit' => '0.00',
                        'credit' => $amount,
                    ],
                ],
            ],
            actor: $actor,
        );

        $postedJournal = $this->journalPostingService->postWithinTransaction($workspace, $journalDraft, $actor);

        $event = LiabilityEvent::query()->create([
            'workspace_id' => $workspace->id,
            'liability_id' => $liability->id,
            'event_type' => LiabilityEventType::INITIAL_RECOGNITION,
            'event_date' => $eventDate,
            'amount' => $amount,
            'principal_amount' => $amount,
            'interest_amount' => '0.00',
            'counterpart_coa_id' => $debitCoaId,
            'cash_bank_account_id' => $cashBankAccountId,
            'journal_entry_id' => $postedJournal->id,
            'is_opening_balance' => $isOpeningBalance,
            'description' => $description,
            'created_by' => $actor->id,
        ]);

        if ($isOpeningBalance) {
            $liability->opening_journal_entry_id = $postedJournal->id;
            if ($liability->registration_mode === 'HISTORICAL') {
                $liability->registration_mode = 'OPENING_BALANCE';
            }
        } elseif ($liability->registration_mode === 'HISTORICAL') {
            $liability->registration_mode = 'RECOGNITION';
        }

        $liability->is_historical = false;
        if ($liability->start_date === null) {
            $liability->start_date = $eventDate;
        }
        if (DecimalAmount::isZero((string) $liability->initial_amount)) {
            $liability->initial_amount = $amount;
        }
        $liability->save();
        $this->balanceSyncService->syncLiabilityBalances($liability);

        $this->auditService->record(
            workspaceId: $workspace->id,
            liabilityId: $liability->id,
            eventType: LiabilityAuditEventType::LIABILITY_RECOGNIZED,
            actorId: $actor->id,
            metadata: [
                'liability_code' => $liability->liability_code,
                'event_id' => $event->id,
                'amount' => $amount,
                'is_opening_balance' => $isOpeningBalance,
                'journal_entry_id' => $postedJournal->id,
                'journal_number' => $postedJournal->journal_number,
            ],
        );

        return $event;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function recordRepaymentWithinTransaction(
        Workspace $workspace,
        Liability $liability,
        array $data,
        User $actor,
    ): LiabilityEvent {
        if ($liability->isPaidOff() || ! DecimalAmount::isPositive((string) $liability->outstanding_amount)) {
            throw ValidationException::withMessages([
                'liability' => ['Kewajiban ini sudah lunas atau tidak memiliki sisa pokok untuk dibayarkan.'],
            ]);
        }

        $principal = DecimalAmount::parse($data['principal_amount'] ?? null);
        $interest = DecimalAmount::parse($data['interest_amount'] ?? '0.00');

        if ($principal === null || ! DecimalAmount::isPositive($principal)) {
            throw ValidationException::withMessages([
                'principal_amount' => ['Jumlah pembayaran pokok harus lebih besar dari nol.'],
            ]);
        }

        if ($interest === null) {
            throw ValidationException::withMessages([
                'interest_amount' => ['Jumlah bunga harus berupa angka desimal non-negatif yang valid.'],
            ]);
        }

        if (bccomp($principal, (string) $liability->outstanding_amount, 2) === 1) {
            throw ValidationException::withMessages([
                'principal_amount' => ['Pembayaran pokok tidak boleh melebihi sisa kewajiban saat ini.'],
            ]);
        }

        $cashBankId = (string) ($data['cash_bank_account_id'] ?? '');
        if ($cashBankId === '') {
            throw ValidationException::withMessages([
                'cash_bank_account_id' => ['Akun Kas & Bank pembayaran wajib dipilih.'],
            ]);
        }

        $liabilityCoa = $this->validationService->resolveActiveLiabilityCoa($workspace->id, $liability->liability_coa_id);
        $cashBank = $this->validationService->resolveActiveCashBank($workspace->id, $cashBankId);

        $interestCoaId = null;
        if (DecimalAmount::isPositive($interest)) {
            $rawInterestCoaId = isset($data['interest_expense_coa_id']) ? (string) $data['interest_expense_coa_id'] : '';
            if ($rawInterestCoaId === '') {
                throw ValidationException::withMessages([
                    'interest_expense_coa_id' => ['Akun COA beban bunga (EXPENSE) wajib dipilih saat pembayaran menyertakan bunga.'],
                ]);
            }
            $interestCoa = $this->validationService->resolveActiveCoa(
                $workspace->id,
                $rawInterestCoaId,
                AccountType::EXPENSE,
                'interest_expense_coa_id',
            );
            $interestCoaId = $interestCoa->id;
        }

        $totalPayment = bcadd($principal, $interest, 2);
        $eventDate = (string) ($data['event_date'] ?? $data['repayment_date']);
        $description = isset($data['description']) && trim((string) $data['description']) !== ''
            ? trim((string) $data['description'])
            : "Pembayaran kewajiban {$liability->liability_code} ({$liability->name})";

        $lines = [
            [
                'account_id' => $liabilityCoa->id,
                'description' => "Pokok: {$description}",
                'debit' => $principal,
                'credit' => '0.00',
            ],
        ];

        if ($interestCoaId !== null && DecimalAmount::isPositive($interest)) {
            $lines[] = [
                'account_id' => $interestCoaId,
                'description' => "Bunga: {$description}",
                'debit' => $interest,
                'credit' => '0.00',
            ];
        }

        $lines[] = [
            'account_id' => $cashBank->linked_coa_id,
            'description' => $description,
            'debit' => '0.00',
            'credit' => $totalPayment,
        ];

        $journalDraft = $this->journalEntryService->createDraftWithinTransaction(
            workspace: $workspace,
            data: [
                'journal_date' => $eventDate,
                'description' => $description,
                'reference_number' => $liability->liability_code,
                'lines' => $lines,
            ],
            actor: $actor,
        );

        $postedJournal = $this->journalPostingService->postWithinTransaction($workspace, $journalDraft, $actor);

        $event = LiabilityEvent::query()->create([
            'workspace_id' => $workspace->id,
            'liability_id' => $liability->id,
            'event_type' => LiabilityEventType::REPAYMENT,
            'event_date' => $eventDate,
            'amount' => $totalPayment,
            'principal_amount' => $principal,
            'interest_amount' => $interest,
            'counterpart_coa_id' => $cashBank->linked_coa_id,
            'cash_bank_account_id' => $cashBank->id,
            'interest_expense_coa_id' => $interestCoaId,
            'journal_entry_id' => $postedJournal->id,
            'is_opening_balance' => false,
            'description' => $description,
            'created_by' => $actor->id,
        ]);

        $newOutstanding = $this->balanceSyncService->syncLiabilityBalances($liability);
        $liability->refresh();

        $this->auditService->record(
            workspaceId: $workspace->id,
            liabilityId: $liability->id,
            eventType: LiabilityAuditEventType::LIABILITY_REPAID,
            actorId: $actor->id,
            metadata: [
                'liability_code' => $liability->liability_code,
                'event_id' => $event->id,
                'principal_amount' => $principal,
                'interest_amount' => $interest,
                'total_payment' => $totalPayment,
                'outstanding_amount' => $newOutstanding,
                'status' => $liability->status->value,
                'journal_entry_id' => $postedJournal->id,
                'journal_number' => $postedJournal->journal_number,
            ],
        );

        Log::info('liability.repaid', [
            'workspace_id' => $workspace->id,
            'liability_id' => $liability->id,
            'event_id' => $event->id,
            'journal_entry_id' => $postedJournal->id,
            'principal' => $principal,
            'interest' => $interest,
            'actor_user_id' => $actor->id,
        ]);

        return $event;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function recordAdjustmentWithinTransaction(
        Workspace $workspace,
        Liability $liability,
        array $data,
        User $actor,
    ): LiabilityEvent {
        $amount = DecimalAmount::parse($data['amount'] ?? null);
        if ($amount === null || ! DecimalAmount::isPositive($amount)) {
            throw ValidationException::withMessages([
                'amount' => ['Nominal penyesuaian kewajiban harus lebih besar dari nol.'],
            ]);
        }

        $direction = strtoupper((string) ($data['adjustment_direction'] ?? ''));
        if (! in_array($direction, ['INCREASE', 'DECREASE'], true)) {
            throw ValidationException::withMessages([
                'adjustment_direction' => ['Arah penyesuaian harus INCREASE atau DECREASE.'],
            ]);
        }

        if ($direction === 'DECREASE' && bccomp($amount, (string) $liability->outstanding_amount, 2) === 1) {
            throw ValidationException::withMessages([
                'amount' => ['Penurunan penyesuaian tidak boleh melebihi sisa kewajiban saat ini.'],
            ]);
        }

        $counterpartCoaId = isset($data['counterpart_coa_id']) ? (string) $data['counterpart_coa_id'] : '';
        if ($counterpartCoaId === '') {
            throw ValidationException::withMessages([
                'counterpart_coa_id' => ['Akun COA lawan wajib dipilih untuk penyesuaian kewajiban.'],
            ]);
        }

        $liabilityCoa = $this->validationService->resolveActiveLiabilityCoa($workspace->id, $liability->liability_coa_id);
        $counterpartCoa = $this->validationService->resolveActiveCoa($workspace->id, $counterpartCoaId);

        if ($counterpartCoa->id === $liabilityCoa->id) {
            throw ValidationException::withMessages([
                'counterpart_coa_id' => ['Akun COA lawan tidak boleh sama dengan akun COA kewajiban.'],
            ]);
        }

        $eventDate = (string) $data['event_date'];
        $description = trim((string) $data['description']);

        $lines = $direction === 'INCREASE'
            ? [
                ['account_id' => $counterpartCoa->id, 'description' => $description, 'debit' => $amount, 'credit' => '0.00'],
                ['account_id' => $liabilityCoa->id, 'description' => $description, 'debit' => '0.00', 'credit' => $amount],
            ]
            : [
                ['account_id' => $liabilityCoa->id, 'description' => $description, 'debit' => $amount, 'credit' => '0.00'],
                ['account_id' => $counterpartCoa->id, 'description' => $description, 'debit' => '0.00', 'credit' => $amount],
            ];

        $journalDraft = $this->journalEntryService->createDraftWithinTransaction(
            workspace: $workspace,
            data: [
                'journal_date' => $eventDate,
                'description' => "Penyesuaian kewajiban {$liability->liability_code}: {$description}",
                'reference_number' => $liability->liability_code,
                'lines' => $lines,
            ],
            actor: $actor,
        );

        $postedJournal = $this->journalPostingService->postWithinTransaction($workspace, $journalDraft, $actor);

        $event = LiabilityEvent::query()->create([
            'workspace_id' => $workspace->id,
            'liability_id' => $liability->id,
            'event_type' => LiabilityEventType::LIABILITY_ADJUSTMENT,
            'event_date' => $eventDate,
            'amount' => $amount,
            'principal_amount' => $amount,
            'interest_amount' => '0.00',
            'counterpart_coa_id' => $counterpartCoa->id,
            'journal_entry_id' => $postedJournal->id,
            'is_opening_balance' => false,
            'adjustment_direction' => $direction,
            'description' => $description,
            'created_by' => $actor->id,
        ]);

        $liability->is_historical = false;
        $liability->save();
        $newOutstanding = $this->balanceSyncService->syncLiabilityBalances($liability);

        $this->auditService->record(
            workspaceId: $workspace->id,
            liabilityId: $liability->id,
            eventType: LiabilityAuditEventType::LIABILITY_ADJUSTED,
            actorId: $actor->id,
            metadata: [
                'liability_code' => $liability->liability_code,
                'event_id' => $event->id,
                'direction' => $direction,
                'amount' => $amount,
                'outstanding_amount' => $newOutstanding,
                'journal_entry_id' => $postedJournal->id,
                'journal_number' => $postedJournal->journal_number,
            ],
        );

        return $event;
    }
}
