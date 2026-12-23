<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\CashBankAccountType;
use App\Enums\CategoryType;
use App\Enums\NormalBalance;
use App\Enums\PartyType;
use App\Enums\PaymentMethodType;
use App\Enums\TransactionStatus;
use App\Enums\WorkspaceRole;
use App\Enums\WorkspaceType;
use App\Models\Account;
use App\Models\CashBankAccount;
use App\Models\Category;
use App\Models\FinancialTransaction;
use App\Models\JournalEntry;
use App\Models\PaymentMethod;
use App\Models\RelatedParty;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class UnifiedTransactionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, string>  $extra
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
     *     incomeCategory: Category,
     *     expenseCategory: Category,
     *     paymentMethod: PaymentMethod,
     *     customerParty: RelatedParty
     * }
     */
    private function createFixture(): array
    {
        $owner = User::factory()->create(['name' => 'Pemilik Utama']);
        $admin = User::factory()->create(['name' => 'Admin Keuangan']);
        $member = User::factory()->create(['name' => 'Staf Transaksi']);
        $viewer = User::factory()->create(['name' => 'Auditor Baca']);

        $workspace = Workspace::query()->create([
            'name' => 'Workspace Unified Test',
            'slug' => 'ws-unified-'.Str::lower(Str::random(6)),
            'type' => WorkspaceType::PERSONAL,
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
            'name' => 'Kas Kecil',
            'account_type' => AccountType::ASSET,
            'normal_balance' => NormalBalance::DEBIT,
            'is_active' => true,
            'is_system' => false,
        ]);

        $bankCoa = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '1102',
            'name' => 'Bank BCA',
            'account_type' => AccountType::ASSET,
            'normal_balance' => NormalBalance::DEBIT,
            'is_active' => true,
            'is_system' => false,
        ]);

        $incomeCoa = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '4101',
            'name' => 'Pendapatan Jasa',
            'account_type' => AccountType::INCOME,
            'normal_balance' => NormalBalance::CREDIT,
            'is_active' => true,
            'is_system' => false,
        ]);

        $expenseCoa = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '5101',
            'name' => 'Beban Operasional',
            'account_type' => AccountType::EXPENSE,
            'normal_balance' => NormalBalance::DEBIT,
            'is_active' => true,
            'is_system' => false,
        ]);

        $cashAccount = CashBankAccount::query()->create([
            'workspace_id' => $workspace->id,
            'linked_coa_id' => $cashCoa->id,
            'name' => 'Kas Harian',
            'account_type' => CashBankAccountType::CASH,
            'is_active' => true,
        ]);

        $bankAccount = CashBankAccount::query()->create([
            'workspace_id' => $workspace->id,
            'linked_coa_id' => $bankCoa->id,
            'name' => 'Rekening BCA Utama',
            'account_type' => CashBankAccountType::BANK,
            'institution_name' => 'Bank BCA',
            'account_number' => '1234567890',
            'is_active' => true,
        ]);

        $incomeCategory = Category::query()->create([
            'workspace_id' => $workspace->id,
            'name' => 'Jasa Konsultasi',
            'type' => CategoryType::INCOME,
            'linked_coa_id' => $incomeCoa->id,
            'is_active' => true,
        ]);

        $expenseCategory = Category::query()->create([
            'workspace_id' => $workspace->id,
            'name' => 'Perlengkapan Kantor',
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

        $customerParty = RelatedParty::query()->create([
            'workspace_id' => $workspace->id,
            'name' => 'PT Nusantara Abadi',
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
            'incomeCategory',
            'expenseCategory',
            'paymentMethod',
            'customerParty',
        );
    }

    public function test_unified_list_returns_all_types_without_duplication_and_supports_all_filters(): void
    {
        $f = $this->createFixture();
        $wsId = $f['workspace']->id;

        $this->loginAs($f['owner']);

        // 1. Income (posted, amount 1250000.75, with related party)
        $incomeRes = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/transactions/income", [
            'transaction_date' => '2026-12-10',
            'amount' => '1250000.75',
            'category_id' => $f['incomeCategory']->id,
            'cash_bank_account_id' => $f['bankAccount']->id,
            'payment_method_id' => $f['paymentMethod']->id,
            'related_party_id' => $f['customerParty']->id,
            'description' => 'Pembayaran proyek Desember',
            'reference_number' => 'INV-2026-001',
        ])->assertCreated();
        $incomeId = $incomeRes->json('transaction.id');

        $this->withHeaders($this->spaHeaders([
            'Idempotency-Key' => (string) Str::uuid(),
        ]))->postJson("/api/workspaces/{$wsId}/transactions/{$incomeId}/post")->assertOk();

        // 2. Expense (posted & reversed via journal reversal, amount 9000.00 to verify numeric sorting/filtering)
        $this->loginAs($f['member']);
        $expenseRes = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/transactions/expense", [
            'transaction_date' => '2026-12-12',
            'amount' => '9000.00',
            'category_id' => $f['expenseCategory']->id,
            'cash_bank_account_id' => $f['cashAccount']->id,
            'payment_method_id' => $f['paymentMethod']->id,
            'description' => 'Biaya materai',
            'reference_number' => 'EXP-09',
        ])->assertCreated();
        $expenseId = $expenseRes->json('transaction.id');

        $postedExpense = $this->withHeaders($this->spaHeaders([
            'Idempotency-Key' => (string) Str::uuid(),
        ]))->postJson("/api/workspaces/{$wsId}/transactions/{$expenseId}/post")->assertOk();
        $expenseJournalId = $postedExpense->json('transaction.journal_entry_id');

        $this->withHeaders($this->spaHeaders([
            'Idempotency-Key' => (string) Str::uuid(),
        ]))->postJson("/api/workspaces/{$wsId}/journals/{$expenseJournalId}/reverse", [
            'reversal_date' => '2026-12-13',
            'reason' => 'Salah nominal pencatatan',
        ])->assertCreated();

        // 3. Transfer (draft, amount 25000.00)
        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/transactions/transfer", [
            'transaction_date' => '2026-12-15',
            'amount' => '25000.00',
            'source_account_id' => $f['bankAccount']->id,
            'destination_account_id' => $f['cashAccount']->id,
            'description' => 'Isi ulang kas kecil',
            'reference_number' => 'TRF-15',
        ])->assertCreated();

        // 4. Standalone General Journal (draft, amount 75000.00)
        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/journals", [
            'journal_date' => '2026-12-18',
            'description' => 'Penyesuaian beban akhir bulan',
            'reference_number' => 'MEMO-18',
            'lines' => [
                ['account_id' => $f['expenseCoa']->id, 'description' => 'Penyesuaian', 'debit' => '75000.00', 'credit' => '0'],
                ['account_id' => $f['cashCoa']->id, 'description' => 'Kas', 'debit' => '0', 'credit' => '75000.00'],
            ],
        ])->assertCreated();

        // Total unified rows = 5 (income + expense + reversal general journal + transfer draft + standalone journal draft)
        // Notably: generated journals for income & expense MUST NOT be duplicated!
        $allRes = $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsId}/transactions?per_page=20")
            ->assertOk();

        $this->assertSame(5, $allRes->json('meta.total'));
        $types = collect($allRes->json('transactions'))->pluck('transaction_type')->all();
        $this->assertContains('INCOME', $types);
        $this->assertContains('EXPENSE', $types);
        $this->assertContains('TRANSFER', $types);
        $this->assertContains('GENERAL_JOURNAL', $types);

        // Search by related party name
        $searchParty = $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsId}/transactions?search=".urlencode('Nusantara'))
            ->assertOk();
        $this->assertSame(1, $searchParty->json('meta.total'));
        $this->assertSame($incomeId, $searchParty->json('transactions.0.id'));
        $this->assertSame('1250000.75', $searchParty->json('transactions.0.amount'));

        // Filter by status=REVERSED (derived state, original transaction status remains POSTED)
        $reversedFilter = $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsId}/transactions?status=REVERSED")
            ->assertOk();
        $this->assertSame(1, $reversedFilter->json('meta.total'));
        $this->assertSame($expenseId, $reversedFilter->json('transactions.0.id'));
        $this->assertSame('POSTED', $reversedFilter->json('transactions.0.status'));
        $this->assertTrue($reversedFilter->json('transactions.0.is_reversed'));
        $this->assertSame('DIBALIKKAN', $reversedFilter->json('transactions.0.derived_state'));

        // Filter by status=POSTED excludes reversed original expense, includes income + posted reversal journal
        $postedFilter = $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsId}/transactions?status=POSTED")
            ->assertOk();
        $postedIds = collect($postedFilter->json('transactions'))->pluck('id')->all();
        $this->assertContains($incomeId, $postedIds);
        $this->assertNotContains($expenseId, $postedIds);

        // Numeric amount range: min_amount=20000 excludes 9000.00!
        $amountFilter = $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsId}/transactions?min_amount=20000&max_amount=100000")
            ->assertOk();
        $this->assertSame(2, $amountFilter->json('meta.total'));

        // Cash & Bank filter covers income/expense/transfer involving bankAccount
        $bankFilter = $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsId}/transactions?cash_bank_account_id={$f['bankAccount']->id}")
            ->assertOk();
        $this->assertSame(2, $bankFilter->json('meta.total'));

        // Combined filters: category + creator + date_from + date_to
        $combined = $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsId}/transactions?category_id={$f['incomeCategory']->id}&created_by={$f['owner']->id}&date_from=2026-12-01&date_to=2026-12-11")
            ->assertOk();
        $this->assertSame(1, $combined->json('meta.total'));
        $this->assertSame($incomeId, $combined->json('transactions.0.id'));

        // Pagination check
        $page1 = $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsId}/transactions?per_page=2&page=1")
            ->assertOk();
        $page2 = $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsId}/transactions?per_page=2&page=2")
            ->assertOk();
        $this->assertCount(2, $page1->json('transactions'));
        $this->assertCount(2, $page2->json('transactions'));
        $this->assertSame(3, $page1->json('meta.last_page'));
        $this->assertNotSame(
            $page1->json('transactions.0.id'),
            $page2->json('transactions.0.id'),
        );
    }

    public function test_transaction_detail_includes_journal_lines_and_reversal_metadata_only_when_reversed(): void
    {
        $f = $this->createFixture();
        $wsId = $f['workspace']->id;

        $this->loginAs($f['admin']);

        $incomeRes = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/transactions/income", [
            'transaction_date' => '2026-12-20',
            'amount' => '500000.00',
            'category_id' => $f['incomeCategory']->id,
            'cash_bank_account_id' => $f['bankAccount']->id,
            'payment_method_id' => $f['paymentMethod']->id,
            'description' => 'Pendapatan konsultasi',
        ])->assertCreated();
        $incomeId = $incomeRes->json('transaction.id');

        $this->withHeaders($this->spaHeaders([
            'Idempotency-Key' => (string) Str::uuid(),
        ]))->postJson("/api/workspaces/{$wsId}/transactions/{$incomeId}/post")->assertOk();

        // Non-reversed detail shows journal lines, no reversal info
        $detailBefore = $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsId}/transactions/{$incomeId}")
            ->assertOk();

        $this->assertFalse($detailBefore->json('transaction.journal_entry.is_reversed'));
        $this->assertNull($detailBefore->json('transaction.journal_entry.reversal_journal'));
        $this->assertNull($detailBefore->json('transaction.journal_entry.reversal_reason'));
        $this->assertCount(2, $detailBefore->json('transaction.journal_entry.lines'));

        // Reverse journal and check detail reflects complete reversal metadata while original stays POSTED
        $journalId = $detailBefore->json('transaction.journal_entry.id');
        $revRes = $this->withHeaders($this->spaHeaders([
            'Idempotency-Key' => (string) Str::uuid(),
        ]))->postJson("/api/workspaces/{$wsId}/journals/{$journalId}/reverse", [
            'reversal_date' => '2026-12-21',
            'reason' => 'Faktur dibatalkan pelanggan',
        ])->assertCreated();

        $reversalJournalId = $revRes->json('reversal_journal.id');
        $reversalJournalNumber = $revRes->json('reversal_journal.journal_number');

        $detailAfter = $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsId}/transactions/{$incomeId}")
            ->assertOk();

        $this->assertSame('POSTED', $detailAfter->json('transaction.status'));
        $this->assertTrue($detailAfter->json('transaction.journal_entry.is_reversed'));
        $this->assertSame('DIBALIKKAN', $detailAfter->json('transaction.journal_entry.derived_state'));
        $this->assertSame($reversalJournalId, $detailAfter->json('transaction.journal_entry.reversal_journal_id'));
        $this->assertSame($reversalJournalNumber, $detailAfter->json('transaction.journal_entry.reversal_journal.journal_number'));
        $this->assertSame('Faktur dibatalkan pelanggan', $detailAfter->json('transaction.journal_entry.reversal_reason'));
        $this->assertSame($f['admin']->name, $detailAfter->json('transaction.journal_entry.reverser.name'));

        // Original transaction remains immutable
        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$wsId}/transactions/{$incomeId}", [
                'description' => 'Coba ubah setelah dibalik',
            ])
            ->assertStatus(422);

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$wsId}/transactions/{$incomeId}")
            ->assertStatus(422);
    }

    public function test_viewer_can_read_unified_list_and_other_workspace_is_isolated(): void
    {
        $f = $this->createFixture();
        $wsId = $f['workspace']->id;

        $otherUser = User::factory()->create();
        $otherWs = Workspace::query()->create([
            'name' => 'Workspace Lain',
            'slug' => 'ws-other-'.Str::lower(Str::random(6)),
            'type' => WorkspaceType::PERSONAL,
            'owner_id' => $otherUser->id,
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $otherWs->id,
            'user_id' => $otherUser->id,
            'role' => WorkspaceRole::OWNER,
            'joined_at' => now(),
        ]);

        FinancialTransaction::query()->create([
            'workspace_id' => $f['workspace']->id,
            'transaction_number' => 'TRX-2026-000001',
            'transaction_type' => 'INCOME',
            'transaction_date' => '2026-12-20',
            'amount' => '100000.00',
            'category_id' => $f['incomeCategory']->id,
            'cash_bank_account_id' => $f['cashAccount']->id,
            'payment_method_id' => $f['paymentMethod']->id,
            'status' => TransactionStatus::DRAFT,
            'created_by' => $f['owner']->id,
        ]);

        JournalEntry::query()->create([
            'workspace_id' => $otherWs->id,
            'journal_date' => '2026-12-20',
            'description' => 'Jurnal workspace lain',
            'total_debit' => '50000.00',
            'total_credit' => '50000.00',
            'created_by' => $otherUser->id,
        ]);

        // Viewer can read unified list for their workspace
        $this->loginAs($f['viewer']);
        $res = $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsId}/transactions")
            ->assertOk();
        $this->assertSame(1, $res->json('meta.total'));

        // Other workspace user is denied access to this workspace's unified list
        $this->loginAs($otherUser);
        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsId}/transactions")
            ->assertForbidden();
    }
}
