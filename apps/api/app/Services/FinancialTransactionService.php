<?php

namespace App\Services;

use App\Enums\TransactionAuditEventType;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\FinancialTransaction;
use App\Models\User;
use App\Models\Workspace;
use App\Support\HierarchyHelper;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FinancialTransactionService
{
    /** @var array<int, string> */
    public const DETAIL_RELATIONS = [
        'category.linkedCoa',
        'cashBankAccount.linkedCoa',
        'sourceAccount.linkedCoa',
        'destinationAccount.linkedCoa',
        'paymentMethod',
        'relatedParty',
        'journalEntry.lines.account',
        'journalEntry.creator',
        'journalEntry.poster',
        'journalEntry.reverser',
        'journalEntry.reversalJournal',
        'journalEntry.reversalAuditEvent',
        'creator',
        'poster',
    ];

    public function __construct(
        private readonly TransactionValidationService $validationService,
        private readonly TransactionNumberGenerator $numberGenerator,
        private readonly TransactionAuditService $auditService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, FinancialTransaction>
     */
    public function list(
        Workspace $workspace,
        TransactionType $type,
        array $filters,
    ): LengthAwarePaginator {
        $query = FinancialTransaction::query()
            ->forWorkspace($workspace)
            ->where('transaction_type', $type->value)
            ->with([
                'category',
                'cashBankAccount',
                'sourceAccount',
                'destinationAccount',
                'paymentMethod',
                'relatedParty',
                'journalEntry',
                'creator',
                'poster',
            ]);

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            $like = '%'.HierarchyHelper::escapeLike(Str::lower($search)).'%';
            $query->where(function ($subQuery) use ($like): void {
                $subQuery->whereRaw("LOWER(COALESCE(transaction_number, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(description, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(reference_number, '')) LIKE ?", [$like]);
            });
        }

        if (isset($filters['status']) && $filters['status'] !== null && $filters['status'] !== '') {
            $status = $filters['status'] instanceof TransactionStatus
                ? $filters['status']
                : TransactionStatus::from((string) $filters['status']);
            $query->where('status', $status->value);
        }

        if (isset($filters['date_from']) && is_string($filters['date_from']) && $filters['date_from'] !== '') {
            $query->whereDate('transaction_date', '>=', $filters['date_from']);
        }

        if (isset($filters['date_to']) && is_string($filters['date_to']) && $filters['date_to'] !== '') {
            $query->whereDate('transaction_date', '<=', $filters['date_to']);
        }

        $sortBy = isset($filters['sort_by']) && in_array($filters['sort_by'], ['transaction_date', 'created_at', 'amount'], true)
            ? (string) $filters['sort_by']
            : 'transaction_date';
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
     */
    public function createDraft(
        Workspace $workspace,
        TransactionType $type,
        array $data,
        User $actor,
    ): FinancialTransaction {
        return DB::transaction(function () use ($workspace, $type, $data, $actor): FinancialTransaction {
            $normalized = $this->normalizeAttributesForType($type, $data);
            $validated = $this->validationService->validateAndResolveMapping(
                workspaceId: $workspace->id,
                type: $type,
                attributes: $normalized,
            );

            $year = CarbonImmutable::parse((string) $data['transaction_date'])->year;
            $transactionNumber = $this->numberGenerator->nextNumber($workspace->id, $year);

            $transaction = FinancialTransaction::query()->create([
                'workspace_id' => $workspace->id,
                'transaction_number' => $transactionNumber,
                'transaction_type' => $type,
                'transaction_date' => (string) $data['transaction_date'],
                'amount' => $validated['amount'],
                'category_id' => $normalized['category_id'],
                'cash_bank_account_id' => $normalized['cash_bank_account_id'],
                'source_account_id' => $normalized['source_account_id'],
                'destination_account_id' => $normalized['destination_account_id'],
                'payment_method_id' => $normalized['payment_method_id'],
                'related_party_id' => $normalized['related_party_id'],
                'journal_entry_id' => null,
                'description' => $data['description'] ?? null,
                'reference_number' => $data['reference_number'] ?? null,
                'status' => TransactionStatus::DRAFT,
                'created_by' => $actor->id,
                'posted_by' => null,
                'posted_at' => null,
            ]);

            $this->auditService->record(
                workspaceId: $workspace->id,
                transactionId: $transaction->id,
                eventType: TransactionAuditEventType::TRANSACTION_CREATED,
                actorId: $actor->id,
                metadata: [
                    'transaction_number' => $transaction->transaction_number,
                    'transaction_type' => $transaction->transaction_type->value,
                    'transaction_date' => $transaction->transaction_date->format('Y-m-d'),
                    'amount' => (string) $transaction->amount,
                ],
            );

            Log::info('transaction.draft_created', [
                'workspace_id' => $workspace->id,
                'transaction_id' => $transaction->id,
                'transaction_number' => $transaction->transaction_number,
                'transaction_type' => $transaction->transaction_type->value,
                'amount' => $transaction->amount,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);

            return $transaction->load(self::DETAIL_RELATIONS);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(
        Workspace $workspace,
        FinancialTransaction $transaction,
        array $data,
        User $actor,
    ): FinancialTransaction {
        if ($transaction->workspace_id !== $workspace->id) {
            abort(404, 'Transaksi tidak ditemukan pada workspace ini.');
        }

        return DB::transaction(function () use ($workspace, $transaction, $data, $actor): FinancialTransaction {
            /** @var FinancialTransaction $locked */
            $locked = FinancialTransaction::query()
                ->where('id', $transaction->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'transaction' => ['Transaksi yang sudah diposting tidak dapat diubah.'],
                ]);
            }

            $merged = [
                'amount' => array_key_exists('amount', $data) ? $data['amount'] : (string) $locked->amount,
                'category_id' => array_key_exists('category_id', $data) ? $data['category_id'] : $locked->category_id,
                'cash_bank_account_id' => array_key_exists('cash_bank_account_id', $data) ? $data['cash_bank_account_id'] : $locked->cash_bank_account_id,
                'source_account_id' => array_key_exists('source_account_id', $data) ? $data['source_account_id'] : $locked->source_account_id,
                'destination_account_id' => array_key_exists('destination_account_id', $data) ? $data['destination_account_id'] : $locked->destination_account_id,
                'payment_method_id' => array_key_exists('payment_method_id', $data) ? $data['payment_method_id'] : $locked->payment_method_id,
                'related_party_id' => array_key_exists('related_party_id', $data) ? $data['related_party_id'] : $locked->related_party_id,
            ];

            $normalized = $this->normalizeAttributesForType($locked->transaction_type, $merged);
            $validated = $this->validationService->validateAndResolveMapping(
                workspaceId: $workspace->id,
                type: $locked->transaction_type,
                attributes: $normalized,
            );

            if (array_key_exists('transaction_date', $data)) {
                $locked->transaction_date = (string) $data['transaction_date'];
            }
            $locked->amount = $validated['amount'];
            $locked->category_id = $normalized['category_id'];
            $locked->cash_bank_account_id = $normalized['cash_bank_account_id'];
            $locked->source_account_id = $normalized['source_account_id'];
            $locked->destination_account_id = $normalized['destination_account_id'];
            $locked->payment_method_id = $normalized['payment_method_id'];
            $locked->related_party_id = $normalized['related_party_id'];

            if (array_key_exists('description', $data)) {
                $locked->description = $data['description'];
            }
            if (array_key_exists('reference_number', $data)) {
                $locked->reference_number = $data['reference_number'];
            }

            $locked->save();

            $this->auditService->record(
                workspaceId: $workspace->id,
                transactionId: $locked->id,
                eventType: TransactionAuditEventType::TRANSACTION_UPDATED,
                actorId: $actor->id,
                metadata: [
                    'transaction_number' => $locked->transaction_number,
                    'transaction_type' => $locked->transaction_type->value,
                    'transaction_date' => $locked->transaction_date->format('Y-m-d'),
                    'amount' => (string) $locked->amount,
                ],
            );

            Log::info('transaction.draft_updated', [
                'workspace_id' => $workspace->id,
                'transaction_id' => $locked->id,
                'transaction_number' => $locked->transaction_number,
                'transaction_type' => $locked->transaction_type->value,
                'amount' => $locked->amount,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);

            return $locked->load(self::DETAIL_RELATIONS);
        });
    }

    public function deleteDraft(Workspace $workspace, FinancialTransaction $transaction, User $actor): void
    {
        if ($transaction->workspace_id !== $workspace->id) {
            abort(404, 'Transaksi tidak ditemukan pada workspace ini.');
        }

        DB::transaction(function () use ($workspace, $transaction, $actor): void {
            /** @var FinancialTransaction $locked */
            $locked = FinancialTransaction::query()
                ->where('id', $transaction->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'transaction' => ['Transaksi yang sudah diposting tidak dapat dihapus.'],
                ]);
            }

            $transactionId = $locked->id;
            $transactionNumber = $locked->transaction_number;
            $transactionType = $locked->transaction_type->value;
            $amount = (string) $locked->amount;

            $locked->delete();

            $this->auditService->record(
                workspaceId: $workspace->id,
                transactionId: $transactionId,
                eventType: TransactionAuditEventType::TRANSACTION_DELETED,
                actorId: $actor->id,
                metadata: [
                    'transaction_number' => $transactionNumber,
                    'transaction_type' => $transactionType,
                    'amount' => $amount,
                ],
            );

            Log::info('transaction.draft_deleted', [
                'workspace_id' => $workspace->id,
                'transaction_id' => $transactionId,
                'transaction_number' => $transactionNumber,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *     amount: mixed,
     *     category_id: ?string,
     *     cash_bank_account_id: ?string,
     *     source_account_id: ?string,
     *     destination_account_id: ?string,
     *     payment_method_id: ?string,
     *     related_party_id: ?string
     * }
     */
    private function normalizeAttributesForType(TransactionType $type, array $data): array
    {
        $uuidOrNull = static fn (mixed $val): ?string => is_string($val) && trim($val) !== '' ? trim($val) : null;

        return [
            'amount' => $data['amount'] ?? null,
            'category_id' => $uuidOrNull($data['category_id'] ?? null),
            'cash_bank_account_id' => $uuidOrNull($data['cash_bank_account_id'] ?? null),
            'source_account_id' => $uuidOrNull($data['source_account_id'] ?? null),
            'destination_account_id' => $uuidOrNull($data['destination_account_id'] ?? null),
            'payment_method_id' => $uuidOrNull($data['payment_method_id'] ?? null),
            'related_party_id' => $uuidOrNull($data['related_party_id'] ?? null),
        ];
    }
}
