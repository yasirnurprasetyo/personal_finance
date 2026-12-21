<?php

namespace App\Services;

use App\Enums\TransactionAuditEventType;
use App\Enums\TransactionStatus;
use App\Http\Resources\FinancialTransactionResource;
use App\Models\FinancialTransaction;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TransactionPostingService
{
    public const IDEMPOTENCY_ENDPOINT = 'transactions.post';

    public function __construct(
        private readonly TransactionValidationService $validationService,
        private readonly JournalEntryService $journalEntryService,
        private readonly JournalPostingService $journalPostingService,
        private readonly IdempotencyService $idempotencyService,
        private readonly TransactionAuditService $auditService,
    ) {}

    /**
     * Posting transaksi keuangan secara atomik: membuat dan memposting jurnal
     * melalui Accounting Engine dalam satu DB::transaction() yang sama.
     *
     * @param  array<string, mixed>  $requestPayload
     * @return array{status: int, payload: array<string, mixed>, replayed: bool}
     */
    public function post(
        Workspace $workspace,
        FinancialTransaction $transaction,
        User $actor,
        ?string $idempotencyKey = null,
        array $requestPayload = [],
    ): array {
        if ($transaction->workspace_id !== $workspace->id) {
            abort(404, 'Transaksi tidak ditemukan pada workspace ini.');
        }

        $fingerprint = [
            'workspace_id' => $workspace->id,
            'transaction_id' => $transaction->id,
            'payload' => $requestPayload,
        ];

        return $this->idempotencyService->execute(
            workspaceId: $workspace->id,
            userId: $actor->id,
            endpoint: self::IDEMPOTENCY_ENDPOINT,
            idempotencyKey: $idempotencyKey,
            requestFingerprint: $fingerprint,
            callback: function () use ($workspace, $transaction, $actor): array {
                $posted = $this->performAtomicPosting($workspace, $transaction, $actor);

                $resourceData = (new FinancialTransactionResource($posted))->resolve();

                return [
                    'status' => 200,
                    'resource_type' => FinancialTransaction::class,
                    'resource_id' => $posted->id,
                    'payload' => [
                        'message' => 'Transaksi berhasil diposting.',
                        'transaction' => $resourceData,
                    ],
                ];
            },
        );
    }

    private function performAtomicPosting(
        Workspace $workspace,
        FinancialTransaction $transaction,
        User $actor,
    ): FinancialTransaction {
        /** @var FinancialTransaction $locked */
        $locked = FinancialTransaction::query()
            ->where('id', $transaction->id)
            ->where('workspace_id', $workspace->id)
            ->lockForUpdate()
            ->firstOrFail();

        if (! $locked->isDraft()) {
            throw ValidationException::withMessages([
                'transaction' => ['Transaksi yang sudah diposting tidak dapat diposting ulang.'],
            ]);
        }

        if ($locked->journal_entry_id !== null) {
            throw ValidationException::withMessages([
                'transaction' => ['Transaksi ini sudah terhubung dengan entri jurnal.'],
            ]);
        }

        $mapping = $this->validationService->validateAndResolveMapping(
            workspaceId: $workspace->id,
            type: $locked->transaction_type,
            attributes: [
                'amount' => (string) $locked->amount,
                'category_id' => $locked->category_id,
                'cash_bank_account_id' => $locked->cash_bank_account_id,
                'source_account_id' => $locked->source_account_id,
                'destination_account_id' => $locked->destination_account_id,
                'payment_method_id' => $locked->payment_method_id,
                'related_party_id' => $locked->related_party_id,
            ],
        );

        $journalDescription = $this->buildJournalDescription($locked);
        $journalReference = $locked->reference_number ?? $locked->transaction_number;

        // Buat draft jurnal dan posting dalam satu transaksi database yang sama (tanpa nested transaction).
        $journalDraft = $this->journalEntryService->createDraftWithinTransaction(
            workspace: $workspace,
            data: [
                'journal_date' => $locked->transaction_date->format('Y-m-d'),
                'description' => $journalDescription,
                'reference_number' => $journalReference,
                'lines' => [
                    [
                        'account_id' => $mapping['debit_account_id'],
                        'description' => $mapping['debit_label'],
                        'debit' => $mapping['amount'],
                        'credit' => '0.00',
                    ],
                    [
                        'account_id' => $mapping['credit_account_id'],
                        'description' => $mapping['credit_label'],
                        'debit' => '0.00',
                        'credit' => $mapping['amount'],
                    ],
                ],
            ],
            actor: $actor,
        );

        $postedJournal = $this->journalPostingService->postWithinTransaction(
            workspace: $workspace,
            journal: $journalDraft,
            actor: $actor,
        );

        $postedAt = now();
        $locked->journal_entry_id = $postedJournal->id;
        $locked->status = TransactionStatus::POSTED;
        $locked->posted_by = $actor->id;
        $locked->posted_at = $postedAt;
        $locked->save();

        $this->auditService->record(
            workspaceId: $workspace->id,
            transactionId: $locked->id,
            eventType: TransactionAuditEventType::TRANSACTION_POSTED,
            actorId: $actor->id,
            metadata: [
                'transaction_number' => $locked->transaction_number,
                'transaction_type' => $locked->transaction_type->value,
                'transaction_date' => $locked->transaction_date->format('Y-m-d'),
                'amount' => (string) $locked->amount,
                'journal_entry_id' => $postedJournal->id,
                'journal_number' => $postedJournal->journal_number,
            ],
            timestamp: $postedAt,
        );

        Log::info('transaction.posted', [
            'workspace_id' => $workspace->id,
            'transaction_id' => $locked->id,
            'transaction_number' => $locked->transaction_number,
            'transaction_type' => $locked->transaction_type->value,
            'journal_entry_id' => $postedJournal->id,
            'journal_number' => $postedJournal->journal_number,
            'amount' => $locked->amount,
            'actor_user_id' => $actor->id,
            'posted_at' => $postedAt->toIso8601String(),
        ]);

        return $locked->load(FinancialTransactionService::DETAIL_RELATIONS);
    }

    private function buildJournalDescription(FinancialTransaction $transaction): string
    {
        $prefix = "[{$transaction->transaction_type->label()}] {$transaction->transaction_number}";
        $desc = is_string($transaction->description) ? trim($transaction->description) : '';

        return $desc !== '' ? "{$prefix} - {$desc}" : $prefix;
    }
}
