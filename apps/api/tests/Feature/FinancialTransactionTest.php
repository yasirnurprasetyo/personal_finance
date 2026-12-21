<?php

namespace Tests\Feature;

use App\Contracts\AccountingPeriodGuard;
use App\Enums\AccountType;
use App\Enums\CashBankAccountType;
use App\Enums\CategoryType;
use App\Enums\JournalAuditEventType;
use App\Enums\JournalStatus;
use App\Enums\PartyType;
use App\Enums\PaymentMethodType;
use App\Enums\TransactionAuditEventType;
use App\Enums\TransactionStatus;
use App\Enums\WorkspaceRole;
use App\Enums\WorkspaceType;
use App\Models\Account;
use App\Models\CashBankAccount;
use App\Models\Category;
use App\Models\FinancialTransaction;
use App\Models\JournalAuditEvent;
use App\Models\JournalEntry;
use App\Models\JournalSequence;
use App\Models\PaymentMethod;
use App\Models\RelatedParty;
use App\Models\TransactionAuditEvent;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class FinancialTransactionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function spaHeaders(array $extra = []): array
    {
        return array_merge([
            'Origin' => 'http://localhost:3000',
            'Referer' => 'http://localhost:3000',
        ], $extra);
    }

    private function loginAs(User $user): void
    {
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/logout');

        Auth::forgetGuards();

        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'password',
            ])
            ->assertOk();
    }

    /**
     * @return array{
     *     workspace: Workspace,
     *     owner: User,
     *     admin: User,
     *     member: User,
     *     viewer: User,
     *     cashCoa: Account,
     *     bankCoa: Account,
     *     incomeCoa: Account,
     *     expenseCoa: Account,
     *     cashAccount: CashBankAccount,
     *     bankAccount: CashBankAccount,
     *     inactiveCashAccount: CashBankAccount,
     *     incomeCategory: Category,
     *     expenseCategory: Category,
     *     unlinkedIncomeCategory: Category,
     *     paymentMethod: PaymentMethod,
     *     inactivePaymentMethod: PaymentMethod,
     *     customerParty: RelatedParty
     * }
     */
    private function createWorkspaceFixture(): array
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $viewer = User::factory()->create();

        $workspace = Workspace::query()->create([
            'name' => 'Workspace Transaksi',
            'type' => WorkspaceType::SHARED,
            'owner_id' => $owner->id,
        ]);

        foreach ([
            [$owner, WorkspaceRole::OWNER],
            [$admin, WorkspaceRole::ADMIN],
            [$member, WorkspaceRole::MEMBER],
            [$viewer, WorkspaceRole::VIEWER],
        ] as [$user, $role]) {
            WorkspaceMember::query()->create([
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
                'role' => $role,
                'joined_at' => now(),
            ]);
        }

        $cashCoa = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '1101',
            'name' => 'Kas Tunai',
            'account_type' => AccountType::ASSET,
            'normal_balance' => AccountType::ASSET->expectedNormalBalance(),
            'is_active' => true,
        ]);
        $bankCoa = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '1102',
            'name' => 'Bank BCA',
            'account_type' => AccountType::ASSET,
            'normal_balance' => AccountType::ASSET->expectedNormalBalance(),
            'is_active' => true,
        ]);
        $inactiveCashCoa = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '1103',
            'name' => 'Dompet Nonaktif',
            'account_type' => AccountType::ASSET,
            'normal_balance' => AccountType::ASSET->expectedNormalBalance(),
            'is_active' => true,
        ]);
        $incomeCoa = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '4101',
            'name' => 'Pendapatan Gaji',
            'account_type' => AccountType::INCOME,
            'normal_balance' => AccountType::INCOME->expectedNormalBalance(),
            'is_active' => true,
        ]);
        $expenseCoa = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '5101',
            'name' => 'Beban Konsumsi',
            'account_type' => AccountType::EXPENSE,
            'normal_balance' => AccountType::EXPENSE->expectedNormalBalance(),
            'is_active' => true,
        ]);

        $cashAccount = CashBankAccount::query()->create([
            'workspace_id' => $workspace->id,
            'linked_coa_id' => $cashCoa->id,
            'name' => 'Kas Utama',
            'account_type' => CashBankAccountType::CASH,
            'is_active' => true,
        ]);
        $bankAccount = CashBankAccount::query()->create([
            'workspace_id' => $workspace->id,
            'linked_coa_id' => $bankCoa->id,
            'name' => 'BCA Operasional',
            'account_type' => CashBankAccountType::BANK,
            'institution_name' => 'BCA',
            'account_number' => '1234567890',
            'is_active' => true,
        ]);
        $inactiveCashAccount = CashBankAccount::query()->create([
            'workspace_id' => $workspace->id,
            'linked_coa_id' => $inactiveCashCoa->id,
            'name' => 'OVO Lama',
            'account_type' => CashBankAccountType::E_WALLET,
            'is_active' => false,
        ]);

        $incomeCategory = Category::query()->create([
            'workspace_id' => $workspace->id,
            'name' => 'Gaji Bulanan',
            'type' => CategoryType::INCOME,
            'linked_coa_id' => $incomeCoa->id,
            'is_active' => true,
        ]);
        $unlinkedIncomeCategory = Category::query()->create([
            'workspace_id' => $workspace->id,
            'name' => 'Pendapatan Tanpa COA',
            'type' => CategoryType::INCOME,
            'linked_coa_id' => null,
            'is_active' => true,
        ]);
        $expenseCategory = Category::query()->create([
            'workspace_id' => $workspace->id,
            'name' => 'Makan & Minum',
            'type' => CategoryType::EXPENSE,
            'linked_coa_id' => $expenseCoa->id,
            'is_active' => true,
        ]);

        $paymentMethod = PaymentMethod::query()->create([
            'workspace_id' => $workspace->id,
            'name' => 'Transfer Bank',
            'method_type' => PaymentMethodType::BANK_TRANSFER,
            'is_active' => true,
        ]);
        $inactivePaymentMethod = PaymentMethod::query()->create([
            'workspace_id' => $workspace->id,
            'name' => 'Kartu Lama',
            'method_type' => PaymentMethodType::DEBIT_CARD,
            'is_active' => false,
        ]);

        $customerParty = RelatedParty::query()->create([
            'workspace_id' => $workspace->id,
            'name' => 'PT Klien Nusantara',
            'party_type' => PartyType::CUSTOMER,
            'is_active' => true,
        ]);

        return compact(
            'workspace',
            'owner',
            'admin',
            'member',
            'viewer',
            'cashCoa',
            'bankCoa',
            'incomeCoa',
            'expenseCoa',
            'cashAccount',
            'bankAccount',
            'inactiveCashAccount',
            'incomeCategory',
            'expenseCategory',
            'unlinkedIncomeCategory',
            'paymentMethod',
            'inactivePaymentMethod',
            'customerParty',
        );
    }

    public function test_unauthenticated_requests_to_transaction_endpoints_are_rejected(): void
    {
        $workspaceId = (string) Str::uuid();
        $txId = (string) Str::uuid();

        $this->getJson("/api/workspaces/{$workspaceId}/transactions/income")->assertUnauthorized();
        $this->postJson("/api/workspaces/{$workspaceId}/transactions/income", [])->assertUnauthorized();
        $this->getJson("/api/workspaces/{$workspaceId}/transactions/expense")->assertUnauthorized();
        $this->postJson("/api/workspaces/{$workspaceId}/transactions/expense", [])->assertUnauthorized();
        $this->getJson("/api/workspaces/{$workspaceId}/transactions/transfer")->assertUnauthorized();
        $this->postJson("/api/workspaces/{$workspaceId}/transactions/transfer", [])->assertUnauthorized();
        $this->getJson("/api/workspaces/{$workspaceId}/transactions/{$txId}")->assertUnauthorized();
        $this->putJson("/api/workspaces/{$workspaceId}/transactions/{$txId}", [])->assertUnauthorized();
        $this->deleteJson("/api/workspaces/{$workspaceId}/transactions/{$txId}")->assertUnauthorized();
        $this->postJson("/api/workspaces/{$workspaceId}/transactions/{$txId}/post")->assertUnauthorized();
    }

    public function test_income_draft_validation_and_posting_creates_balanced_journal(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspaceId = $ctx['workspace']->id;

        $otherWs = Workspace::query()->create([
            'name' => 'Workspace Luar',
            'type' => WorkspaceType::PERSONAL,
            'owner_id' => $ctx['owner']->id,
        ]);
        $foreignCashCoa = Account::query()->create([
            'workspace_id' => $otherWs->id,
            'code' => '1101',
            'name' => 'Kas Luar',
            'account_type' => AccountType::ASSET,
            'normal_balance' => AccountType::ASSET->expectedNormalBalance(),
            'is_active' => true,
        ]);
        $foreignCashBank = CashBankAccount::query()->create([
            'workspace_id' => $otherWs->id,
            'linked_coa_id' => $foreignCashCoa->id,
            'name' => 'Kas Luar',
            'account_type' => CashBankAccountType::CASH,
            'is_active' => true,
        ]);

        $this->loginAs($ctx['owner']);

        // Reject expense category on income endpoint
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/transactions/income", [
                'transaction_date' => '2026-12-21',
                'amount' => '1500000.00',
                'category_id' => $ctx['expenseCategory']->id,
                'cash_bank_account_id' => $ctx['bankAccount']->id,
                'payment_method_id' => $ctx['paymentMethod']->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id']);

        // Reject income category without linked COA
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/transactions/income", [
                'transaction_date' => '2026-12-21',
                'amount' => '1500000.00',
                'category_id' => $ctx['unlinkedIncomeCategory']->id,
                'cash_bank_account_id' => $ctx['bankAccount']->id,
                'payment_method_id' => $ctx['paymentMethod']->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id']);

        // Reject inactive cash & bank account
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/transactions/income", [
                'transaction_date' => '2026-12-21',
                'amount' => '1500000.00',
                'category_id' => $ctx['incomeCategory']->id,
                'cash_bank_account_id' => $ctx['inactiveCashAccount']->id,
                'payment_method_id' => $ctx['paymentMethod']->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cash_bank_account_id']);

        // Reject cash & bank account from another workspace
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/transactions/income", [
                'transaction_date' => '2026-12-21',
                'amount' => '1500000.00',
                'category_id' => $ctx['incomeCategory']->id,
                'cash_bank_account_id' => $foreignCashBank->id,
                'payment_method_id' => $ctx['paymentMethod']->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cash_bank_account_id']);

        // Reject inactive payment method and zero/negative amount
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/transactions/income", [
                'transaction_date' => '2026-12-21',
                'amount' => '0.00',
                'category_id' => $ctx['incomeCategory']->id,
                'cash_bank_account_id' => $ctx['bankAccount']->id,
                'payment_method_id' => $ctx['inactivePaymentMethod']->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount', 'payment_method_id']);

        // Create valid income draft
        $createRes = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/transactions/income", [
                'transaction_date' => '2026-12-21',
                'amount' => '2500000.75',
                'category_id' => $ctx['incomeCategory']->id,
                'cash_bank_account_id' => $ctx['bankAccount']->id,
                'payment_method_id' => $ctx['paymentMethod']->id,
                'related_party_id' => $ctx['customerParty']->id,
                'description' => 'Pembayaran proyek Desember',
                'reference_number' => 'INV-2026-12',
            ]);

        $createRes->assertCreated()
            ->assertJsonPath('message', 'Draft transaksi berhasil dibuat.')
            ->assertJsonPath('transaction.transaction_type', 'INCOME')
            ->assertJsonPath('transaction.transaction_number', 'TRX-2026-000001')
            ->assertJsonPath('transaction.status', 'DRAFT')
            ->assertJsonPath('transaction.amount', '2500000.75')
            ->assertJsonPath('transaction.journal_entry_id', null)
            ->assertJsonPath('transaction.cash_bank_account.account_number', '****7890');

        // Draft must not generate any journal entry
        $this->assertDatabaseCount('journal_entries', 0);

        $txId = (string) $createRes->json('transaction.id');

        // Post income transaction
        $postRes = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/transactions/{$txId}/post");

        $postRes->assertOk()
            ->assertJsonPath('message', 'Transaksi berhasil diposting.')
            ->assertJsonPath('transaction.status', 'POSTED')
            ->assertJsonPath('transaction.posted_by', $ctx['owner']->id)
            ->assertJsonPath('transaction.journal_entry.journal_number', 'JRN-2026-000001')
            ->assertJsonPath('transaction.journal_entry.status', 'POSTED')
            ->assertJsonPath('transaction.journal_entry.total_debit', '2500000.75')
            ->assertJsonPath('transaction.journal_entry.total_credit', '2500000.75');

        $journalId = (string) $postRes->json('transaction.journal_entry_id');
        $journal = JournalEntry::query()->with('lines')->findOrFail($journalId);

        $this->assertSame($workspaceId, $journal->workspace_id);
        $this->assertSame(JournalStatus::POSTED, $journal->status);
        $this->assertCount(2, $journal->lines);

        // Debit: Destination Cash & Bank COA; Credit: Income COA
        $this->assertSame($ctx['bankCoa']->id, $journal->lines[0]->account_id);
        $this->assertSame('2500000.75', (string) $journal->lines[0]->debit);
        $this->assertSame('0.00', (string) $journal->lines[0]->credit);

        $this->assertSame($ctx['incomeCoa']->id, $journal->lines[1]->account_id);
        $this->assertSame('0.00', (string) $journal->lines[1]->debit);
        $this->assertSame('2500000.75', (string) $journal->lines[1]->credit);

        // Master data used by transaction cannot be deleted
        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$workspaceId}/cash-bank/{$ctx['bankAccount']->id}")
            ->assertUnprocessable();
        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$workspaceId}/categories/{$ctx['incomeCategory']->id}")
            ->assertUnprocessable();
        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$workspaceId}/payment-methods/{$ctx['paymentMethod']->id}")
            ->assertUnprocessable();
        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$workspaceId}/parties/{$ctx['customerParty']->id}")
            ->assertUnprocessable();
    }

    public function test_expense_draft_validation_and_posting_creates_balanced_journal(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspaceId = $ctx['workspace']->id;

        $this->loginAs($ctx['admin']);

        // Reject income category on expense endpoint
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/transactions/expense", [
                'transaction_date' => '2026-12-21',
                'amount' => '75000.00',
                'category_id' => $ctx['incomeCategory']->id,
                'cash_bank_account_id' => $ctx['cashAccount']->id,
                'payment_method_id' => $ctx['paymentMethod']->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id']);

        // Create and post valid expense
        $createRes = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/transactions/expense", [
                'transaction_date' => '2026-12-21',
                'amount' => '85000.25',
                'category_id' => $ctx['expenseCategory']->id,
                'cash_bank_account_id' => $ctx['cashAccount']->id,
                'payment_method_id' => $ctx['paymentMethod']->id,
                'description' => 'Makan siang tim',
            ])
            ->assertCreated()
            ->assertJsonPath('transaction.transaction_type', 'EXPENSE');

        $txId = (string) $createRes->json('transaction.id');

        $postRes = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/transactions/{$txId}/post")
            ->assertOk()
            ->assertJsonPath('transaction.status', 'POSTED');

        $journalId = (string) $postRes->json('transaction.journal_entry_id');
        $journal = JournalEntry::query()->with('lines')->findOrFail($journalId);

        // Debit: Expense COA; Credit: Source Cash & Bank COA
        $this->assertSame($ctx['expenseCoa']->id, $journal->lines[0]->account_id);
        $this->assertSame('85000.25', (string) $journal->lines[0]->debit);
        $this->assertSame('0.00', (string) $journal->lines[0]->credit);

        $this->assertSame($ctx['cashCoa']->id, $journal->lines[1]->account_id);
        $this->assertSame('0.00', (string) $journal->lines[1]->debit);
        $this->assertSame('85000.25', (string) $journal->lines[1]->credit);
    }

    public function test_transfer_validation_and_posting_between_own_accounts(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspaceId = $ctx['workspace']->id;

        $otherWs = Workspace::query()->create([
            'name' => 'Workspace Lain',
            'type' => WorkspaceType::PERSONAL,
            'owner_id' => $ctx['owner']->id,
        ]);
        $foreignCoa = Account::query()->create([
            'workspace_id' => $otherWs->id,
            'code' => '1101',
            'name' => 'Kas Asing',
            'account_type' => AccountType::ASSET,
            'normal_balance' => AccountType::ASSET->expectedNormalBalance(),
            'is_active' => true,
        ]);
        $foreignCashBank = CashBankAccount::query()->create([
            'workspace_id' => $otherWs->id,
            'linked_coa_id' => $foreignCoa->id,
            'name' => 'Kas Asing',
            'account_type' => CashBankAccountType::CASH,
            'is_active' => true,
        ]);

        $this->loginAs($ctx['member']);

        // Reject identical source and destination
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/transactions/transfer", [
                'transaction_date' => '2026-12-21',
                'amount' => '500000.00',
                'source_account_id' => $ctx['cashAccount']->id,
                'destination_account_id' => $ctx['cashAccount']->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['destination_account_id']);

        // Reject inactive account on transfer
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/transactions/transfer", [
                'transaction_date' => '2026-12-21',
                'amount' => '500000.00',
                'source_account_id' => $ctx['cashAccount']->id,
                'destination_account_id' => $ctx['inactiveCashAccount']->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['destination_account_id']);

        // Reject cross-workspace account on transfer
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/transactions/transfer", [
                'transaction_date' => '2026-12-21',
                'amount' => '500000.00',
                'source_account_id' => $foreignCashBank->id,
                'destination_account_id' => $ctx['bankAccount']->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['source_account_id']);

        // Reject category_id on transfer
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/transactions/transfer", [
                'transaction_date' => '2026-12-21',
                'amount' => '500000.00',
                'source_account_id' => $ctx['cashAccount']->id,
                'destination_account_id' => $ctx['bankAccount']->id,
                'category_id' => $ctx['expenseCategory']->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id']);

        // Valid transfer without category_id, payment_method_id, or related_party_id
        $createRes = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/transactions/transfer", [
                'transaction_date' => '2026-12-21',
                'amount' => '500000.00',
                'source_account_id' => $ctx['cashAccount']->id,
                'destination_account_id' => $ctx['bankAccount']->id,
                'description' => 'Setor tunai ke bank',
            ])
            ->assertCreated()
            ->assertJsonPath('transaction.transaction_type', 'TRANSFER')
            ->assertJsonPath('transaction.category_id', null);

        $txId = (string) $createRes->json('transaction.id');

        $postRes = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/transactions/{$txId}/post")
            ->assertOk()
            ->assertJsonPath('transaction.status', 'POSTED');

        $journalId = (string) $postRes->json('transaction.journal_entry_id');
        $journal = JournalEntry::query()->with('lines')->findOrFail($journalId);

        // Debit: Destination Cash & Bank COA; Credit: Source Cash & Bank COA (neither INCOME nor EXPENSE)
        $this->assertSame($ctx['bankCoa']->id, $journal->lines[0]->account_id);
        $this->assertSame('500000.00', (string) $journal->lines[0]->debit);
        $this->assertSame('0.00', (string) $journal->lines[0]->credit);

        $this->assertSame($ctx['cashCoa']->id, $journal->lines[1]->account_id);
        $this->assertSame('0.00', (string) $journal->lines[1]->debit);
        $this->assertSame('500000.00', (string) $journal->lines[1]->credit);
    }

    public function test_transaction_lifecycle_draft_edit_delete_immutability_idempotency_and_rollback(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspaceId = $ctx['workspace']->id;

        $this->loginAs($ctx['owner']);

        // 1. Create draft -> Update -> Delete (and verify deleted draft number is never reused)
        $draft1 = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/transactions/expense", [
                'transaction_date' => '2026-12-21',
                'amount' => '10000.00',
                'category_id' => $ctx['expenseCategory']->id,
                'cash_bank_account_id' => $ctx['cashAccount']->id,
                'payment_method_id' => $ctx['paymentMethod']->id,
                'description' => 'Draft awal',
            ])
            ->assertCreated()
            ->assertJsonPath('transaction.transaction_number', 'TRX-2026-000001')
            ->json('transaction');

        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$workspaceId}/transactions/{$draft1['id']}", [
                'amount' => '12500.50',
                'description' => 'Draft diperbarui',
            ])
            ->assertOk()
            ->assertJsonPath('transaction.amount', '12500.50')
            ->assertJsonPath('transaction.description', 'Draft diperbarui');

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$workspaceId}/transactions/{$draft1['id']}")
            ->assertOk();

        $this->assertDatabaseMissing('financial_transactions', ['id' => $draft1['id']]);

        // 2. Next draft gets TRX-2026-000002 (no duplicate number after delete)
        $draft2 = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/transactions/income", [
                'transaction_date' => '2026-12-21',
                'amount' => '50000.00',
                'category_id' => $ctx['incomeCategory']->id,
                'cash_bank_account_id' => $ctx['cashAccount']->id,
                'payment_method_id' => $ctx['paymentMethod']->id,
            ])
            ->assertCreated()
            ->assertJsonPath('transaction.transaction_number', 'TRX-2026-000002')
            ->json('transaction');

        // 3. Simulate AccountingPeriodGuard failure during posting -> atomic rollback of journal, sequence, and transaction
        $toggleableGuard = new class implements AccountingPeriodGuard
        {
            public bool $allow = false;

            public function assertDateIsPostable(Workspace $workspace, CarbonInterface $journalDate): void
            {
                if (! $this->allow) {
                    throw ValidationException::withMessages([
                        'journal_date' => ['Periode akuntansi tertutup.'],
                    ]);
                }
            }
        };
        $this->app->instance(AccountingPeriodGuard::class, $toggleableGuard);

        $idempotencyKey = (string) Str::uuid();
        $this->postJson(
            "/api/workspaces/{$workspaceId}/transactions/{$draft2['id']}/post",
            [],
            $this->spaHeaders(['Idempotency-Key' => $idempotencyKey]),
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['journal_date']);

        $this->assertDatabaseCount('journal_entries', 0);
        $this->assertDatabaseCount('journal_sequences', 0);
        $txAfterFail = FinancialTransaction::query()->findOrFail($draft2['id']);
        $this->assertSame(TransactionStatus::DRAFT, $txAfterFail->status);
        $this->assertNull($txAfterFail->journal_entry_id);

        // 4. Allow posting -> succeeds with Idempotency-Key, replay returns identical response, conflict returns 409
        $toggleableGuard->allow = true;

        $postRes = $this->postJson(
            "/api/workspaces/{$workspaceId}/transactions/{$draft2['id']}/post",
            [],
            $this->spaHeaders(['Idempotency-Key' => $idempotencyKey]),
        )
            ->assertOk()
            ->assertHeaderMissing('X-Idempotent-Replayed')
            ->assertJsonPath('transaction.status', 'POSTED')
            ->assertJsonPath('transaction.journal_entry.journal_number', 'JRN-2026-000001');

        $this->postJson(
            "/api/workspaces/{$workspaceId}/transactions/{$draft2['id']}/post",
            [],
            $this->spaHeaders(['Idempotency-Key' => $idempotencyKey]),
        )
            ->assertOk()
            ->assertHeader('X-Idempotent-Replayed', 'true')
            ->assertJsonPath('transaction.journal_entry_id', $postRes->json('transaction.journal_entry_id'));

        $this->assertDatabaseCount('journal_entries', 1);
        $this->assertSame(
            1,
            JournalSequence::query()->where('workspace_id', $workspaceId)->where('year', 2026)->value('last_number'),
        );

        // Conflict when reusing same Idempotency-Key with different payload
        $this->postJson(
            "/api/workspaces/{$workspaceId}/transactions/{$draft2['id']}/post",
            ['extra' => 'different'],
            $this->spaHeaders(['Idempotency-Key' => $idempotencyKey]),
        )
            ->assertStatus(409);

        // Re-posting without matching key is rejected
        $this->postJson(
            "/api/workspaces/{$workspaceId}/transactions/{$draft2['id']}/post",
            [],
            $this->spaHeaders(),
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['transaction']);

        // 5. Posted transaction cannot be updated or deleted via API or Eloquent model
        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$workspaceId}/transactions/{$draft2['id']}", ['amount' => '99999.00'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['transaction']);

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$workspaceId}/transactions/{$draft2['id']}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['transaction']);

        $postedTx = FinancialTransaction::query()->findOrFail($draft2['id']);
        $updateBlocked = false;
        try {
            $postedTx->amount = '999.00';
            $postedTx->save();
        } catch (LogicException) {
            $updateBlocked = true;
        }
        $this->assertTrue($updateBlocked);

        $deleteBlocked = false;
        try {
            $postedTx->delete();
        } catch (LogicException) {
            $deleteBlocked = true;
        }
        $this->assertTrue($deleteBlocked);

        // 6. Verify audit events recorded for both transaction and linked journal
        $draft1Events = TransactionAuditEvent::query()
            ->where('workspace_id', $workspaceId)
            ->where('transaction_id', $draft1['id'])
            ->orderBy('id')
            ->get();
        $this->assertSame(
            [
                TransactionAuditEventType::TRANSACTION_CREATED,
                TransactionAuditEventType::TRANSACTION_UPDATED,
                TransactionAuditEventType::TRANSACTION_DELETED,
            ],
            $draft1Events->pluck('event_type')->all(),
        );

        $draft2Events = TransactionAuditEvent::query()
            ->where('workspace_id', $workspaceId)
            ->where('transaction_id', $draft2['id'])
            ->orderBy('id')
            ->get();
        $this->assertSame(
            [
                TransactionAuditEventType::TRANSACTION_CREATED,
                TransactionAuditEventType::TRANSACTION_POSTED,
            ],
            $draft2Events->pluck('event_type')->all(),
        );

        $journalEvents = JournalAuditEvent::query()
            ->where('journal_id', $postRes->json('transaction.journal_entry_id'))
            ->orderBy('event_timestamp')
            ->get();
        $this->assertSame(
            [
                JournalAuditEventType::JOURNAL_CREATED,
                JournalAuditEventType::JOURNAL_POSTED,
            ],
            $journalEvents->pluck('event_type')->all(),
        );
    }

    public function test_rbac_listing_filters_and_cross_workspace_isolation(): void
    {
        $ctx = $this->createWorkspaceFixture();
        $workspaceId = $ctx['workspace']->id;

        // Create drafts by OWNER, ADMIN, MEMBER
        foreach ([$ctx['owner'], $ctx['admin'], $ctx['member']] as $index => $actor) {
            $this->loginAs($actor);
            $this->withHeaders($this->spaHeaders())
                ->postJson("/api/workspaces/{$workspaceId}/transactions/income", [
                    'transaction_date' => '2026-12-0'.($index + 1),
                    'amount' => (100000 + $index).'.00',
                    'category_id' => $ctx['incomeCategory']->id,
                    'cash_bank_account_id' => $ctx['cashAccount']->id,
                    'payment_method_id' => $ctx['paymentMethod']->id,
                    'description' => 'Pemasukan '.$index,
                ])
                ->assertCreated();
        }

        $firstTxId = (string) FinancialTransaction::query()
            ->where('workspace_id', $workspaceId)
            ->orderBy('transaction_date')
            ->value('id');

        // VIEWER can list and view detail, but cannot create, update, delete, or post
        $this->loginAs($ctx['viewer']);

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/transactions/income?per_page=2&page=1")
            ->assertOk()
            ->assertJsonCount(2, 'transactions')
            ->assertJsonPath('meta.total', 3);

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/transactions/{$firstTxId}")
            ->assertOk();

        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/transactions/income", [
                'transaction_date' => '2026-12-21',
                'amount' => '10000.00',
                'category_id' => $ctx['incomeCategory']->id,
                'cash_bank_account_id' => $ctx['cashAccount']->id,
                'payment_method_id' => $ctx['paymentMethod']->id,
            ])
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$workspaceId}/transactions/{$firstTxId}", ['description' => 'Ilegal'])
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$workspaceId}/transactions/{$firstTxId}")
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/transactions/{$firstTxId}/post")
            ->assertForbidden();

        // Cross-workspace isolation
        $otherOwner = User::factory()->create();
        $otherWs = Workspace::query()->create([
            'name' => 'Workspace Lain',
            'type' => WorkspaceType::PERSONAL,
            'owner_id' => $otherOwner->id,
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $otherWs->id,
            'user_id' => $otherOwner->id,
            'role' => WorkspaceRole::OWNER,
            'joined_at' => now(),
        ]);

        $this->loginAs($otherOwner);

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/transactions/income")
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$otherWs->id}/transactions/{$firstTxId}")
            ->assertNotFound();

        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$otherWs->id}/transactions/{$firstTxId}/post")
            ->assertNotFound();
    }
}
