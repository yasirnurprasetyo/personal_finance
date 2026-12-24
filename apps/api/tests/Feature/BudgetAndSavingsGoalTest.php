<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\BudgetAuditEventType;
use App\Enums\BudgetRealizationStatus;
use App\Enums\BudgetStatus;
use App\Enums\CashBankAccountType;
use App\Enums\CategoryType;
use App\Enums\NormalBalance;
use App\Enums\PaymentMethodType;
use App\Enums\SavingsContributionStatus;
use App\Enums\SavingsGoalAuditEventType;
use App\Enums\SavingsGoalStatus;
use App\Enums\WorkspaceRole;
use App\Enums\WorkspaceType;
use App\Models\Account;
use App\Models\BudgetAuditEvent;
use App\Models\CashBankAccount;
use App\Models\Category;
use App\Models\JournalEntry;
use App\Models\PaymentMethod;
use App\Models\SavingsGoalAuditEvent;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class BudgetAndSavingsGoalTest extends TestCase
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
     *     savingsCoa: Account,
     *     incomeCoa: Account,
     *     foodExpenseCoa: Account,
     *     transportExpenseCoa: Account,
     *     cashAccount: CashBankAccount,
     *     savingsAccount: CashBankAccount,
     *     incomeCategory: Category,
     *     foodCategory: Category,
     *     transportCategory: Category,
     *     paymentMethod: PaymentMethod
     * }
     */
    private function createFixture(): array
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $viewer = User::factory()->create();

        $workspace = Workspace::query()->create([
            'name' => 'Workspace Budget & Savings',
            'slug' => 'ws-bs-'.Str::lower(Str::random(6)),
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
            'name' => 'Kas Harian',
            'account_type' => AccountType::ASSET,
            'normal_balance' => NormalBalance::DEBIT,
            'is_active' => true,
            'is_system' => false,
        ]);

        $savingsCoa = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '1102',
            'name' => 'Rekening Tabungan',
            'account_type' => AccountType::ASSET,
            'normal_balance' => NormalBalance::DEBIT,
            'is_active' => true,
            'is_system' => false,
        ]);

        $incomeCoa = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '4101',
            'name' => 'Pendapatan Gaji',
            'account_type' => AccountType::INCOME,
            'normal_balance' => NormalBalance::CREDIT,
            'is_active' => true,
            'is_system' => false,
        ]);

        $foodExpenseCoa = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '5101',
            'name' => 'Beban Konsumsi',
            'account_type' => AccountType::EXPENSE,
            'normal_balance' => NormalBalance::DEBIT,
            'is_active' => true,
            'is_system' => false,
        ]);

        $transportExpenseCoa = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '5102',
            'name' => 'Beban Transportasi',
            'account_type' => AccountType::EXPENSE,
            'normal_balance' => NormalBalance::DEBIT,
            'is_active' => true,
            'is_system' => false,
        ]);

        $cashAccount = CashBankAccount::query()->create([
            'workspace_id' => $workspace->id,
            'linked_coa_id' => $cashCoa->id,
            'name' => 'Dompet Kas',
            'account_type' => CashBankAccountType::CASH,
            'is_active' => true,
        ]);

        $savingsAccount = CashBankAccount::query()->create([
            'workspace_id' => $workspace->id,
            'linked_coa_id' => $savingsCoa->id,
            'name' => 'Tabungan BCA',
            'account_type' => CashBankAccountType::BANK,
            'is_active' => true,
        ]);

        $incomeCategory = Category::query()->create([
            'workspace_id' => $workspace->id,
            'name' => 'Gaji Bulanan',
            'type' => CategoryType::INCOME,
            'linked_coa_id' => $incomeCoa->id,
            'is_active' => true,
        ]);

        $foodCategory = Category::query()->create([
            'workspace_id' => $workspace->id,
            'name' => 'Konsumsi & Belanja',
            'type' => CategoryType::EXPENSE,
            'linked_coa_id' => $foodExpenseCoa->id,
            'is_active' => true,
        ]);

        $transportCategory = Category::query()->create([
            'workspace_id' => $workspace->id,
            'name' => 'Transportasi',
            'type' => CategoryType::EXPENSE,
            'linked_coa_id' => $transportExpenseCoa->id,
            'is_active' => true,
        ]);

        $paymentMethod = PaymentMethod::query()->create([
            'workspace_id' => $workspace->id,
            'name' => 'Tunai',
            'method_type' => PaymentMethodType::CASH,
            'is_active' => true,
        ]);

        return compact(
            'workspace',
            'owner',
            'admin',
            'member',
            'viewer',
            'cashCoa',
            'savingsCoa',
            'incomeCoa',
            'foodExpenseCoa',
            'transportExpenseCoa',
            'cashAccount',
            'savingsAccount',
            'incomeCategory',
            'foodCategory',
            'transportCategory',
            'paymentMethod',
        );
    }

    public function test_budget_lifecycle_items_validation_and_overlap_prevention(): void
    {
        $f = $this->createFixture();
        $wsId = $f['workspace']->id;

        $this->loginAs($f['owner']);

        // Create and delete a disposable DRAFT budget
        $tempDraft = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/budgets", [
            'name' => 'Draft Sementara',
            'period_type' => 'MONTHLY',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ])->assertCreated();
        $tempDraftId = $tempDraft->json('budget.id');

        $this->withHeaders($this->spaHeaders())->deleteJson("/api/workspaces/{$wsId}/budgets/{$tempDraftId}")->assertOk();

        // Create main budget (cannot activate while empty)
        $budgetRes = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/budgets", [
            'name' => 'Anggaran Desember 2026',
            'period_type' => 'MONTHLY',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ])->assertCreated();
        $budgetId = $budgetRes->json('budget.id');
        $this->assertStringStartsWith('BDG-2026-', $budgetRes->json('budget.budget_number'));

        // Empty budget cannot be activated
        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/budgets/{$budgetId}/activate")->assertStatus(422);

        // INCOME category must be rejected
        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/budgets/{$budgetId}/items", [
            'category_id' => $f['incomeCategory']->id,
            'planned_amount' => '1000000.00',
        ])->assertStatus(422);

        // Add EXPENSE items & prevent duplicate category in same budget
        $foodItemRes = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/budgets/{$budgetId}/items", [
            'category_id' => $f['foodCategory']->id,
            'planned_amount' => '1000000.00',
            'description' => 'Makan bulanan',
        ])->assertCreated();
        $foodItemId = $foodItemRes->json('item.id');

        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/budgets/{$budgetId}/items", [
            'category_id' => $f['foodCategory']->id,
            'planned_amount' => '500000.00',
        ])->assertStatus(422);

        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/budgets/{$budgetId}/items", [
            'category_id' => $f['transportCategory']->id,
            'planned_amount' => '500000.00',
        ])->assertCreated();

        // Update item amount
        $this->withHeaders($this->spaHeaders())->putJson("/api/workspaces/{$wsId}/budgets/{$budgetId}/items/{$foodItemId}", [
            'planned_amount' => '1200000.00',
        ])->assertOk();

        // Activate budget
        $activated = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/budgets/{$budgetId}/activate")->assertOk();
        $this->assertSame(BudgetStatus::ACTIVE->value, $activated->json('budget.status'));

        // Active budget cannot be deleted
        $this->withHeaders($this->spaHeaders())->deleteJson("/api/workspaces/{$wsId}/budgets/{$budgetId}")->assertStatus(422);

        // Overlapping active budget for same category & period must be rejected to avoid double counting
        $overlapDraft = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/budgets", [
            'name' => 'Anggaran Tumpang Tindih',
            'period_type' => 'MONTHLY',
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-25',
            'items' => [
                ['category_id' => $f['foodCategory']->id, 'planned_amount' => '300000.00'],
            ],
        ])->assertCreated();
        $overlapId = $overlapDraft->json('budget.id');

        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/budgets/{$overlapId}/activate")->assertStatus(422);

        // Close budget and verify immutability of CLOSED allocations
        $closed = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/budgets/{$budgetId}/close")->assertOk();
        $this->assertSame(BudgetStatus::CLOSED->value, $closed->json('budget.status'));

        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/budgets/{$budgetId}/items", [
            'category_id' => $f['transportCategory']->id,
            'planned_amount' => '100000.00',
        ])->assertStatus(422);

        $this->assertTrue(BudgetAuditEvent::query()->where('budget_id', $budgetId)->where('event_type', BudgetAuditEventType::BUDGET_ACTIVATED->value)->exists());
        $this->assertTrue(BudgetAuditEvent::query()->where('budget_id', $budgetId)->where('event_type', BudgetAuditEventType::BUDGET_CLOSED->value)->exists());
    }

    public function test_budget_realization_calculation_thresholds_and_reversal_accuracy(): void
    {
        $f = $this->createFixture();
        $wsId = $f['workspace']->id;

        $this->loginAs($f['admin']);

        $budgetRes = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/budgets", [
            'name' => 'Realisasi Desember',
            'period_type' => 'MONTHLY',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'items' => [
                ['category_id' => $f['foodCategory']->id, 'planned_amount' => '1000000.00'],
                ['category_id' => $f['transportCategory']->id, 'planned_amount' => '500000.00'],
            ],
        ])->assertCreated();
        $budgetId = $budgetRes->json('budget.id');
        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/budgets/{$budgetId}/activate")->assertOk();

        // 1. DRAFT expense (must NOT count)
        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/transactions/expense", [
            'transaction_date' => '2026-12-05',
            'amount' => '400000.00',
            'category_id' => $f['foodCategory']->id,
            'cash_bank_account_id' => $f['cashAccount']->id,
            'payment_method_id' => $f['paymentMethod']->id,
            'description' => 'Draft tidak boleh terhitung',
        ])->assertCreated();

        // 2. POSTED Income & Transfer & General Journal (must NOT count)
        $inc = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/transactions/income", [
            'transaction_date' => '2026-12-05',
            'amount' => '5000000.00',
            'category_id' => $f['incomeCategory']->id,
            'cash_bank_account_id' => $f['cashAccount']->id,
            'payment_method_id' => $f['paymentMethod']->id,
        ])->assertCreated();
        $this->withHeaders($this->spaHeaders(['Idempotency-Key' => (string) Str::uuid()]))
            ->postJson("/api/workspaces/{$wsId}/transactions/{$inc->json('transaction.id')}/post")->assertOk();

        $trf = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/transactions/transfer", [
            'transaction_date' => '2026-12-05',
            'amount' => '200000.00',
            'source_account_id' => $f['cashAccount']->id,
            'destination_account_id' => $f['savingsAccount']->id,
        ])->assertCreated();
        $this->withHeaders($this->spaHeaders(['Idempotency-Key' => (string) Str::uuid()]))
            ->postJson("/api/workspaces/{$wsId}/transactions/{$trf->json('transaction.id')}/post")->assertOk();

        // General journal touching foodExpenseCoa must NOT auto-count toward budget actual
        $gj = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/journals", [
            'journal_date' => '2026-12-06',
            'description' => 'Penyesuaian jurnal umum manual',
            'lines' => [
                ['account_id' => $f['foodExpenseCoa']->id, 'debit' => '300000.00', 'credit' => '0'],
                ['account_id' => $f['cashCoa']->id, 'debit' => '0', 'credit' => '300000.00'],
            ],
        ])->assertCreated();
        $this->withHeaders($this->spaHeaders(['Idempotency-Key' => (string) Str::uuid()]))
            ->postJson("/api/workspaces/{$wsId}/journals/{$gj->json('journal.id')}/post")->assertOk();

        // 3. POSTED out-of-range expense (must NOT count)
        $outRange = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/transactions/expense", [
            'transaction_date' => '2026-11-30',
            'amount' => '250000.00',
            'category_id' => $f['foodCategory']->id,
            'cash_bank_account_id' => $f['cashAccount']->id,
            'payment_method_id' => $f['paymentMethod']->id,
        ])->assertCreated();
        $this->withHeaders($this->spaHeaders(['Idempotency-Key' => (string) Str::uuid()]))
            ->postJson("/api/workspaces/{$wsId}/transactions/{$outRange->json('transaction.id')}/post")->assertOk();

        // 4. POSTED Food expense 850,000 -> WARNING (85.00%)
        $expFood = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/transactions/expense", [
            'transaction_date' => '2026-12-10',
            'amount' => '850000.00',
            'category_id' => $f['foodCategory']->id,
            'cash_bank_account_id' => $f['cashAccount']->id,
            'payment_method_id' => $f['paymentMethod']->id,
        ])->assertCreated();
        $this->withHeaders($this->spaHeaders(['Idempotency-Key' => (string) Str::uuid()]))
            ->postJson("/api/workspaces/{$wsId}/transactions/{$expFood->json('transaction.id')}/post")->assertOk();

        // 5. POSTED Transport expense 550,000 -> OVER_BUDGET (110.00%), plus 100,000 that gets reversed
        $expTrans1 = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/transactions/expense", [
            'transaction_date' => '2026-12-11',
            'amount' => '550000.00',
            'category_id' => $f['transportCategory']->id,
            'cash_bank_account_id' => $f['cashAccount']->id,
            'payment_method_id' => $f['paymentMethod']->id,
        ])->assertCreated();
        $this->withHeaders($this->spaHeaders(['Idempotency-Key' => (string) Str::uuid()]))
            ->postJson("/api/workspaces/{$wsId}/transactions/{$expTrans1->json('transaction.id')}/post")->assertOk();

        $expTransReversed = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/transactions/expense", [
            'transaction_date' => '2026-12-12',
            'amount' => '100000.00',
            'category_id' => $f['transportCategory']->id,
            'cash_bank_account_id' => $f['cashAccount']->id,
            'payment_method_id' => $f['paymentMethod']->id,
        ])->assertCreated();
        $postedReversed = $this->withHeaders($this->spaHeaders(['Idempotency-Key' => (string) Str::uuid()]))
            ->postJson("/api/workspaces/{$wsId}/transactions/{$expTransReversed->json('transaction.id')}/post")->assertOk();
        $reversedJournalId = $postedReversed->json('transaction.journal_entry_id');

        $this->withHeaders($this->spaHeaders(['Idempotency-Key' => (string) Str::uuid()]))
            ->postJson("/api/workspaces/{$wsId}/journals/{$reversedJournalId}/reverse", [
                'reversal_date' => '2026-12-13',
                'reason' => 'Dibatalkan karena refund',
            ])->assertCreated();

        $realization = $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsId}/budgets/{$budgetId}/realization")
            ->assertOk();

        // Total planned = 1,500,000; Total actual = 850,000 + 550,000 = 1,400,000 (93.33% -> WARNING)
        $this->assertSame('1500000.00', $realization->json('realization.planned_amount'));
        $this->assertSame('1400000.00', $realization->json('realization.actual_amount'));
        $this->assertSame('100000.00', $realization->json('realization.remaining_amount'));
        $this->assertSame('93.33', $realization->json('realization.usage_percentage'));
        $this->assertSame(BudgetRealizationStatus::WARNING->value, $realization->json('realization.realization_status'));

        $items = collect($realization->json('realization.items'))->keyBy('category_id');
        $this->assertSame('850000.00', $items[$f['foodCategory']->id]['actual_amount']);
        $this->assertSame(BudgetRealizationStatus::WARNING->value, $items[$f['foodCategory']->id]['realization_status']);

        $this->assertSame('550000.00', $items[$f['transportCategory']->id]['actual_amount']);
        $this->assertSame('-50000.00', $items[$f['transportCategory']->id]['remaining_amount']);
        $this->assertSame(BudgetRealizationStatus::OVER_BUDGET->value, $items[$f['transportCategory']->id]['realization_status']);
    }

    public function test_savings_goal_lifecycle_contributions_transfer_validation_and_reversal_sync(): void
    {
        $f = $this->createFixture();
        $wsId = $f['workspace']->id;

        $this->loginAs($f['member']);

        // Create Savings Goal
        $goalRes = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/savings-goals", [
            'name' => 'Dana Darurat Keluarga',
            'target_amount' => '1000000.00',
            'start_date' => '2026-12-01',
            'target_date' => '2027-06-01',
        ])->assertCreated();
        $goalId = $goalRes->json('savings_goal.id');
        $this->assertStringStartsWith('SVG-2026-', $goalRes->json('savings_goal.goal_number'));

        // Pause prevents contributions; Resume allows again
        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/savings-goals/{$goalId}/pause")->assertOk();
        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/savings-goals/{$goalId}/contributions", [
            'contribution_date' => '2026-12-05',
            'amount' => '200000.00',
        ])->assertStatus(422);

        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/savings-goals/{$goalId}/resume")->assertOk();

        // Create internal contribution without transfer -> MUST NOT create any journal
        $journalCountBefore = JournalEntry::query()->where('workspace_id', $wsId)->count();
        $contrib1 = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/savings-goals/{$goalId}/contributions", [
            'contribution_date' => '2026-12-05',
            'amount' => '400000.00',
            'description' => 'Alokasi internal awal',
        ])->assertCreated();

        $this->assertSame($journalCountBefore, JournalEntry::query()->where('workspace_id', $wsId)->count());
        $this->assertSame('400000.00', $contrib1->json('progress.total_saved'));
        $this->assertSame('600000.00', $contrib1->json('progress.remaining_target'));
        $this->assertSame('40.00', $contrib1->json('progress.progress_percentage'));

        // Goal with contribution history cannot be permanently deleted
        $this->withHeaders($this->spaHeaders())->deleteJson("/api/workspaces/{$wsId}/savings-goals/{$goalId}")->assertStatus(422);

        // Create & post a TRANSFER transaction (600,000) and a DRAFT transfer + INCOME transaction to test validation
        $draftTrf = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/transactions/transfer", [
            'transaction_date' => '2026-12-10',
            'amount' => '600000.00',
            'source_account_id' => $f['cashAccount']->id,
            'destination_account_id' => $f['savingsAccount']->id,
        ])->assertCreated();
        $draftTrfId = $draftTrf->json('transaction.id');

        // Draft transfer cannot be referenced
        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/savings-goals/{$goalId}/contributions", [
            'contribution_date' => '2026-12-10',
            'amount' => '600000.00',
            'transfer_transaction_id' => $draftTrfId,
        ])->assertStatus(422);

        $postedTrf = $this->withHeaders($this->spaHeaders(['Idempotency-Key' => (string) Str::uuid()]))
            ->postJson("/api/workspaces/{$wsId}/transactions/{$draftTrfId}/post")->assertOk();
        $trfJournalId = $postedTrf->json('transaction.journal_entry_id');

        // Contribution exceeding remaining target (600,000.01) is rejected
        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/savings-goals/{$goalId}/contributions", [
            'contribution_date' => '2026-12-10',
            'amount' => '600000.01',
        ])->assertStatus(422);

        // Valid transfer-linked contribution completes the goal automatically (no extra journal created!)
        $journalCountAfterTransfer = JournalEntry::query()->where('workspace_id', $wsId)->count();
        $contrib2 = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/savings-goals/{$goalId}/contributions", [
            'contribution_date' => '2026-12-10',
            'amount' => '600000.00',
            'transfer_transaction_id' => $draftTrfId,
            'description' => 'Setoran transfer ke tabungan',
        ])->assertCreated();
        $contrib2Id = $contrib2->json('contribution.id');

        $this->assertSame($journalCountAfterTransfer, JournalEntry::query()->where('workspace_id', $wsId)->count());
        $this->assertSame('1000000.00', $contrib2->json('progress.total_saved'));
        $this->assertSame('0.00', $contrib2->json('progress.remaining_target'));
        $this->assertSame(SavingsGoalStatus::COMPLETED->value, $contrib2->json('progress.status'));

        // Reversing the transfer journal invalidates the contribution & reverts COMPLETED -> ACTIVE
        $this->withHeaders($this->spaHeaders(['Idempotency-Key' => (string) Str::uuid()]))
            ->postJson("/api/workspaces/{$wsId}/journals/{$trfJournalId}/reverse", [
                'reversal_date' => '2026-12-11',
                'reason' => 'Transfer dibatalkan',
            ])->assertCreated();

        $progressAfterReverse = $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsId}/savings-goals/{$goalId}/progress")
            ->assertOk();
        $this->assertSame('400000.00', $progressAfterReverse->json('progress.total_saved'));
        $this->assertSame('600000.00', $progressAfterReverse->json('progress.remaining_target'));
        $this->assertSame(SavingsGoalStatus::ACTIVE->value, $progressAfterReverse->json('progress.status'));

        $contribList = $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsId}/savings-goals/{$goalId}/contributions")
            ->assertOk();
        $contribMap = collect($contribList->json('contributions'))->keyBy('id');
        $this->assertSame(SavingsContributionStatus::INVALIDATED_BY_REVERSAL->value, $contribMap[$contrib2Id]['status']);

        // Cannot reuse the reversed transfer or another valid transfer twice
        $validTrf2 = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/transactions/transfer", [
            'transaction_date' => '2026-12-12',
            'amount' => '300000.00',
            'source_account_id' => $f['cashAccount']->id,
            'destination_account_id' => $f['savingsAccount']->id,
        ])->assertCreated();
        $validTrf2Id = $validTrf2->json('transaction.id');
        $this->withHeaders($this->spaHeaders(['Idempotency-Key' => (string) Str::uuid()]))
            ->postJson("/api/workspaces/{$wsId}/transactions/{$validTrf2Id}/post")->assertOk();

        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/savings-goals/{$goalId}/contributions", [
            'contribution_date' => '2026-12-12',
            'amount' => '200000.00',
            'transfer_transaction_id' => $validTrf2Id,
        ])->assertCreated();

        // Reusing same transfer for a second contribution must fail
        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/savings-goals/{$goalId}/contributions", [
            'contribution_date' => '2026-12-12',
            'amount' => '100000.00',
            'transfer_transaction_id' => $validTrf2Id,
        ])->assertStatus(422);

        $this->assertTrue(SavingsGoalAuditEvent::query()->where('savings_goal_id', $goalId)->where('event_type', SavingsGoalAuditEventType::SAVINGS_CONTRIBUTION_CANCELLED->value)->exists());
    }

    public function test_rbac_viewer_and_cross_workspace_isolation_for_budgets_and_savings_goals(): void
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

        $otherExpenseCoa = Account::query()->create([
            'workspace_id' => $otherWs->id,
            'code' => '5101',
            'name' => 'Beban Lain',
            'account_type' => AccountType::EXPENSE,
            'normal_balance' => NormalBalance::DEBIT,
            'is_active' => true,
            'is_system' => false,
        ]);
        $otherCategory = Category::query()->create([
            'workspace_id' => $otherWs->id,
            'name' => 'Kategori Workspace Lain',
            'type' => CategoryType::EXPENSE,
            'linked_coa_id' => $otherExpenseCoa->id,
            'is_active' => true,
        ]);

        $this->loginAs($f['owner']);
        $budgetRes = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/budgets", [
            'name' => 'Budget Isolasi',
            'period_type' => 'MONTHLY',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ])->assertCreated();
        $budgetId = $budgetRes->json('budget.id');

        // Reject cross-workspace category in budget item
        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/budgets/{$budgetId}/items", [
            'category_id' => $otherCategory->id,
            'planned_amount' => '100000.00',
        ])->assertStatus(422);

        $goalRes = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/savings-goals", [
            'name' => 'Goal Isolasi',
            'target_amount' => '500000.00',
            'start_date' => '2026-12-01',
        ])->assertCreated();
        $goalId = $goalRes->json('savings_goal.id');

        // VIEWER can read but cannot mutate
        $this->loginAs($f['viewer']);
        $this->withHeaders($this->spaHeaders())->getJson("/api/workspaces/{$wsId}/budgets")->assertOk();
        $this->withHeaders($this->spaHeaders())->getJson("/api/workspaces/{$wsId}/budgets/{$budgetId}/realization")->assertOk();
        $this->withHeaders($this->spaHeaders())->getJson("/api/workspaces/{$wsId}/savings-goals")->assertOk();
        $this->withHeaders($this->spaHeaders())->getJson("/api/workspaces/{$wsId}/savings-goals/{$goalId}/progress")->assertOk();

        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/budgets", [
            'name' => 'Ditolak',
            'period_type' => 'MONTHLY',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ])->assertForbidden();
        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/savings-goals/{$goalId}/contributions", [
            'contribution_date' => '2026-12-05',
            'amount' => '100000.00',
        ])->assertForbidden();

        // Cross-workspace user is denied
        $this->loginAs($otherUser);
        $this->withHeaders($this->spaHeaders())->getJson("/api/workspaces/{$wsId}/budgets/{$budgetId}")->assertForbidden();
        $this->withHeaders($this->spaHeaders())->getJson("/api/workspaces/{$wsId}/savings-goals/{$goalId}")->assertForbidden();
    }
}
