<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\AssetAuditEventType;
use App\Enums\AssetStatus;
use App\Enums\CashBankAccountType;
use App\Enums\LiabilityAuditEventType;
use App\Enums\LiabilityStatus;
use App\Enums\NormalBalance;
use App\Enums\WorkspaceRole;
use App\Enums\WorkspaceType;
use App\Models\Account;
use App\Models\Asset;
use App\Models\AssetAuditEvent;
use App\Models\CashBankAccount;
use App\Models\JournalEntry;
use App\Models\Liability;
use App\Models\LiabilityAuditEvent;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class AssetAndLiabilityTest extends TestCase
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
     *     bankCoa: Account,
     *     fixedAssetCoa: Account,
     *     liabilityCoa: Account,
     *     equityCoa: Account,
     *     interestExpenseCoa: Account,
     *     revalIncomeCoa: Account,
     *     disposalLossCoa: Account,
     *     bankAccount: CashBankAccount
     * }
     */
    private function createFixture(): array
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $viewer = User::factory()->create();

        $workspace = Workspace::query()->create([
            'name' => 'Workspace Aset & Kewajiban',
            'slug' => 'ws-al-'.Str::lower(Str::random(6)),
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

        $bankCoa = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '1102',
            'name' => 'Bank BCA',
            'account_type' => AccountType::ASSET,
            'normal_balance' => NormalBalance::DEBIT,
            'is_active' => true,
            'is_system' => false,
        ]);

        $fixedAssetCoa = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '1201',
            'name' => 'Kendaraan & Peralatan',
            'account_type' => AccountType::ASSET,
            'normal_balance' => NormalBalance::DEBIT,
            'is_active' => true,
            'is_system' => false,
        ]);

        $liabilityCoa = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '2101',
            'name' => 'Utang Kredit Kendaraan',
            'account_type' => AccountType::LIABILITY,
            'normal_balance' => NormalBalance::CREDIT,
            'is_active' => true,
            'is_system' => false,
        ]);

        $equityCoa = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '3101',
            'name' => 'Saldo Awal Ekuitas',
            'account_type' => AccountType::EQUITY,
            'normal_balance' => NormalBalance::CREDIT,
            'is_active' => true,
            'is_system' => false,
        ]);

        $interestExpenseCoa = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '5201',
            'name' => 'Beban Bunga Pinjaman',
            'account_type' => AccountType::EXPENSE,
            'normal_balance' => NormalBalance::DEBIT,
            'is_active' => true,
            'is_system' => false,
        ]);

        $revalIncomeCoa = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '4201',
            'name' => 'Surplus Penyesuaian Aset',
            'account_type' => AccountType::INCOME,
            'normal_balance' => NormalBalance::CREDIT,
            'is_active' => true,
            'is_system' => false,
        ]);

        $disposalLossCoa = Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => '5301',
            'name' => 'Penghapusbukuan Pelepasan Aset',
            'account_type' => AccountType::EXPENSE,
            'normal_balance' => NormalBalance::DEBIT,
            'is_active' => true,
            'is_system' => false,
        ]);

        $bankAccount = CashBankAccount::query()->create([
            'workspace_id' => $workspace->id,
            'linked_coa_id' => $bankCoa->id,
            'name' => 'Rekening BCA',
            'account_type' => CashBankAccountType::BANK,
            'is_active' => true,
        ]);

        return compact(
            'workspace',
            'owner',
            'admin',
            'member',
            'viewer',
            'bankCoa',
            'fixedAssetCoa',
            'liabilityCoa',
            'equityCoa',
            'interestExpenseCoa',
            'revalIncomeCoa',
            'disposalLossCoa',
            'bankAccount',
        );
    }

    public function test_historical_asset_registration_does_not_create_journal_and_separates_market_value(): void
    {
        $f = $this->createFixture();
        $wsId = $f['workspace']->id;

        $this->loginAs($f['owner']);

        $res = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/assets", [
            'asset_code' => 'AST-001',
            'name' => 'Rumah Tinggal Depok',
            'asset_category' => 'PROPERTY',
            'asset_coa_id' => $f['fixedAssetCoa']->id,
            'registration_mode' => 'HISTORICAL',
            'acquisition_date' => '2020-05-10',
            'acquisition_cost' => '850000000.00',
            'current_value' => '1100000000.00',
            'location' => 'Depok',
        ])->assertCreated();

        $assetId = $res->json('asset.id');
        $this->assertTrue($res->json('asset.is_historical'));
        $this->assertSame('0.00', $res->json('asset.carrying_amount'));
        $this->assertNull($res->json('asset.opening_journal_entry_id'));
        $this->assertSame(0, JournalEntry::query()->where('workspace_id', $wsId)->count());

        // Updating estimated market value must not alter accounting carrying amount or generate a journal
        $updateRes = $this->withHeaders($this->spaHeaders())->putJson("/api/workspaces/{$wsId}/assets/{$assetId}", [
            'current_value' => '1250000000.50',
            'notes' => 'Estimasi harga pasar terbaru',
        ])->assertOk();

        $this->assertSame('1250000000.50', $updateRes->json('asset.current_value'));
        $this->assertSame('0.00', $updateRes->json('asset.carrying_amount'));
        $this->assertSame(0, JournalEntry::query()->where('workspace_id', $wsId)->count());
    }

    public function test_opening_balance_asset_creates_balanced_journal_and_prevents_duplicate_opening_recognition(): void
    {
        $f = $this->createFixture();
        $wsId = $f['workspace']->id;

        $this->loginAs($f['admin']);

        $key = (string) Str::uuid();
        $res = $this->withHeaders($this->spaHeaders([
            'Idempotency-Key' => $key,
        ]))->postJson("/api/workspaces/{$wsId}/assets", [
            'asset_code' => 'AST-OB-01',
            'name' => 'Laptop Kerja MacBook',
            'asset_category' => 'ELECTRONICS',
            'asset_coa_id' => $f['fixedAssetCoa']->id,
            'registration_mode' => 'OPENING_BALANCE',
            'effective_date' => '2026-12-01',
            'acquisition_cost' => '24500000.25',
            'counterpart_coa_id' => $f['equityCoa']->id,
            'description' => 'Saldo awal aset elektronik',
        ])->assertCreated();

        $assetId = $res->json('asset.id');
        $journalId = $res->json('asset.opening_journal_entry_id');
        $this->assertNotNull($journalId);
        $this->assertFalse($res->json('asset.is_historical'));
        $this->assertSame('24500000.25', $res->json('asset.carrying_amount'));

        /** @var JournalEntry $journal */
        $journal = JournalEntry::query()->with('lines')->findOrFail($journalId);
        $this->assertSame('POSTED', $journal->status->value);
        $this->assertSame('24500000.25', (string) $journal->total_debit);
        $this->assertSame('24500000.25', (string) $journal->total_credit);

        // Idempotent replay returns exact same asset without duplicating journal
        $replay = $this->withHeaders($this->spaHeaders([
            'Idempotency-Key' => $key,
        ]))->postJson("/api/workspaces/{$wsId}/assets", [
            'asset_code' => 'AST-OB-01',
            'name' => 'Laptop Kerja MacBook',
            'asset_category' => 'ELECTRONICS',
            'asset_coa_id' => $f['fixedAssetCoa']->id,
            'registration_mode' => 'OPENING_BALANCE',
            'effective_date' => '2026-12-01',
            'acquisition_cost' => '24500000.25',
            'counterpart_coa_id' => $f['equityCoa']->id,
            'description' => 'Saldo awal aset elektronik',
        ])->assertCreated();
        $replay->assertHeader('X-Idempotent-Replayed', 'true');
        $this->assertSame(1, JournalEntry::query()->where('workspace_id', $wsId)->count());

        // Duplicate opening balance event must be rejected
        $this->flushHeaders();
        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/assets/{$assetId}/events", [
            'event_type' => 'ACQUISITION',
            'event_date' => '2026-12-02',
            'amount' => '1000000.00',
            'is_opening_balance' => true,
            'counterpart_coa_id' => $f['equityCoa']->id,
            'description' => 'Coba pengakuan saldo awal kedua kali',
        ])->assertStatus(422);
    }

    public function test_asset_acquisition_adjustment_disposal_and_accounting_immutability(): void
    {
        $f = $this->createFixture();
        $wsId = $f['workspace']->id;

        $this->loginAs($f['member']);

        // Reject invalid COA type (EXPENSE instead of ASSET)
        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/assets", [
            'asset_code' => 'AST-BAD',
            'name' => 'Aset Salah COA',
            'asset_category' => 'VEHICLE',
            'asset_coa_id' => $f['interestExpenseCoa']->id,
        ])->assertStatus(422);

        // Acquire asset paid by Cash & Bank
        $res = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/assets", [
            'asset_code' => 'AST-VEH-01',
            'name' => 'Motor Operasional',
            'asset_category' => 'VEHICLE',
            'asset_coa_id' => $f['fixedAssetCoa']->id,
            'registration_mode' => 'ACQUISITION',
            'acquisition_date' => '2026-12-05',
            'acquisition_cost' => '18000000.00',
            'acquisition_source' => 'CASH_BANK',
            'cash_bank_account_id' => $f['bankAccount']->id,
            'description' => 'Pembelian tunai motor',
        ])->assertCreated();

        $assetId = $res->json('asset.id');
        $this->assertSame('18000000.00', $res->json('asset.carrying_amount'));

        // Explicit accounting value adjustment (+2,000,000)
        $adjRes = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/assets/{$assetId}/events", [
            'event_type' => 'VALUE_ADJUSTMENT',
            'event_date' => '2026-12-10',
            'amount' => '2000000.00',
            'adjustment_direction' => 'INCREASE',
            'counterpart_coa_id' => $f['revalIncomeCoa']->id,
            'description' => 'Penambahan aksesori resmi',
        ])->assertCreated();

        $this->assertSame('20000000.00', $adjRes->json('asset.carrying_amount'));

        // Disposal preserves record & derecognizes carrying amount via balanced journal
        $dispRes = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/assets/{$assetId}/dispose", [
            'disposal_date' => '2026-12-20',
            'counterpart_coa_id' => $f['disposalLossCoa']->id,
            'description' => 'Kendaraan dijual / dihapusbukukan',
        ])->assertOk();

        $this->assertSame(AssetStatus::DISPOSED->value, $dispRes->json('asset.status'));
        $this->assertSame('0.00', $dispRes->json('asset.carrying_amount'));
        $this->assertSame('2026-12-20', $dispRes->json('asset.disposed_at'));

        // Disposed asset rejects further acquisition or value adjustment events
        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/assets/{$assetId}/events", [
            'event_type' => 'VALUE_ADJUSTMENT',
            'event_date' => '2026-12-21',
            'amount' => '500000.00',
            'adjustment_direction' => 'INCREASE',
            'counterpart_coa_id' => $f['revalIncomeCoa']->id,
            'description' => 'Penyesuaian tidak sah setelah disposal',
        ])->assertStatus(422);

        // Cannot physically delete asset with accounting history
        /** @var Asset $assetModel */
        $assetModel = Asset::query()->findOrFail($assetId);
        $this->expectException(LogicException::class);
        $assetModel->delete();
    }

    public function test_asset_acquisition_via_liability_recognizes_both_atomically_with_single_journal(): void
    {
        $f = $this->createFixture();
        $wsId = $f['workspace']->id;

        $this->loginAs($f['owner']);

        // Create historical liability shell first
        $liabRes = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/liabilities", [
            'liability_code' => 'LIB-KPM-01',
            'name' => 'Kredit Mobil Keluarga',
            'liability_type' => 'VEHICLE_LOAN',
            'liability_coa_id' => $f['liabilityCoa']->id,
            'registration_mode' => 'HISTORICAL',
            'creditor_name' => 'Leasing Mandiri',
        ])->assertCreated();
        $liabilityId = $liabRes->json('liability.id');

        // Acquire vehicle financed by that liability
        $assetRes = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/assets", [
            'asset_code' => 'AST-CAR-01',
            'name' => 'Mobil Keluarga',
            'asset_category' => 'VEHICLE',
            'asset_coa_id' => $f['fixedAssetCoa']->id,
            'registration_mode' => 'ACQUISITION',
            'acquisition_date' => '2026-12-08',
            'acquisition_cost' => '200000000.00',
            'acquisition_source' => 'LIABILITY',
            'liability_id' => $liabilityId,
            'description' => 'Perolehan kendaraan melalui pembiayaan kredit',
        ])->assertCreated();

        $this->assertSame('200000000.00', $assetRes->json('asset.carrying_amount'));
        $this->assertSame(1, JournalEntry::query()->where('workspace_id', $wsId)->count());

        $liabDetail = $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsId}/liabilities/{$liabilityId}")
            ->assertOk();
        $this->assertSame('200000000.00', $liabDetail->json('liability.outstanding_amount'));
        $this->assertSame(LiabilityStatus::ACTIVE->value, $liabDetail->json('liability.status'));
    }

    public function test_liability_recognition_repayment_with_interest_and_phase6c_reversal_sync(): void
    {
        $f = $this->createFixture();
        $wsId = $f['workspace']->id;

        $this->loginAs($f['owner']);

        // Create liability via recognition (proceeds received into Bank BCA)
        $res = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/liabilities", [
            'liability_code' => 'LIB-001',
            'name' => 'Pinjaman Modal Usaha',
            'liability_type' => 'PERSONAL_LOAN',
            'liability_coa_id' => $f['liabilityCoa']->id,
            'registration_mode' => 'RECOGNITION',
            'start_date' => '2026-12-01',
            'initial_amount' => '10000000.00',
            'interest_rate' => '6.5000',
            'cash_bank_account_id' => $f['bankAccount']->id,
            'description' => 'Pencairan pinjaman ke BCA',
        ])->assertCreated();

        $liabilityId = $res->json('liability.id');
        $this->assertSame('10000000.00', $res->json('liability.outstanding_amount'));
        $this->assertSame(LiabilityStatus::ACTIVE->value, $res->json('liability.status'));

        // Partial repayment with principal + interest separated
        $repayKey = (string) Str::uuid();
        $repay1 = $this->withHeaders($this->spaHeaders([
            'Idempotency-Key' => $repayKey,
        ]))->postJson("/api/workspaces/{$wsId}/liabilities/{$liabilityId}/repayments", [
            'event_date' => '2026-12-10',
            'principal_amount' => '4000000.00',
            'interest_amount' => '150000.00',
            'cash_bank_account_id' => $f['bankAccount']->id,
            'interest_expense_coa_id' => $f['interestExpenseCoa']->id,
            'description' => 'Cicilan ke-1',
        ])->assertCreated();

        $this->assertSame('6000000.00', $repay1->json('liability.outstanding_amount'));
        $this->assertSame('4150000.00', $repay1->json('event.amount'));
        $this->assertSame('4000000.00', $repay1->json('event.principal_amount'));
        $this->assertSame('150000.00', $repay1->json('event.interest_amount'));
        $repay1JournalId = $repay1->json('event.journal_entry_id');

        /** @var JournalEntry $repayJournal */
        $repayJournal = JournalEntry::query()->with('lines')->findOrFail($repay1JournalId);
        $this->assertSame('4150000.00', (string) $repayJournal->total_debit);
        $this->assertSame('4150000.00', (string) $repayJournal->total_credit);
        $this->assertCount(3, $repayJournal->lines);

        // Idempotent repayment replay does not double-count
        $repay1Replay = $this->withHeaders($this->spaHeaders([
            'Idempotency-Key' => $repayKey,
        ]))->postJson("/api/workspaces/{$wsId}/liabilities/{$liabilityId}/repayments", [
            'event_date' => '2026-12-10',
            'principal_amount' => '4000000.00',
            'interest_amount' => '150000.00',
            'cash_bank_account_id' => $f['bankAccount']->id,
            'interest_expense_coa_id' => $f['interestExpenseCoa']->id,
            'description' => 'Cicilan ke-1',
        ])->assertCreated();
        $repay1Replay->assertHeader('X-Idempotent-Replayed', 'true');
        $this->assertSame('6000000.00', $repay1Replay->json('liability.outstanding_amount'));

        // Overpayment exceeding outstanding principal is rejected
        $this->flushHeaders();
        $this->withHeaders($this->spaHeaders([
            'Idempotency-Key' => (string) Str::uuid(),
        ]))->postJson("/api/workspaces/{$wsId}/liabilities/{$liabilityId}/repayments", [
            'event_date' => '2026-12-12',
            'principal_amount' => '6000000.01',
            'cash_bank_account_id' => $f['bankAccount']->id,
            'description' => 'Kelebihan bayar pokok',
        ])->assertStatus(422);

        // Full remaining repayment marks liability as PAID_OFF
        $repay2 = $this->withHeaders($this->spaHeaders([
            'Idempotency-Key' => (string) Str::uuid(),
        ]))->postJson("/api/workspaces/{$wsId}/liabilities/{$liabilityId}/repayments", [
            'event_date' => '2026-12-15',
            'principal_amount' => '6000000.00',
            'interest_amount' => '0.00',
            'cash_bank_account_id' => $f['bankAccount']->id,
            'description' => 'Pelunasan sisa pokok',
        ])->assertCreated();
        $this->assertSame('0.00', $repay2->json('liability.outstanding_amount'));
        $this->assertSame(LiabilityStatus::PAID_OFF->value, $repay2->json('liability.status'));
        $repay2JournalId = $repay2->json('event.journal_entry_id');

        // Reversing the full repayment journal via Phase 6C keeps balance synchronized with journal history!
        $this->withHeaders($this->spaHeaders([
            'Idempotency-Key' => (string) Str::uuid(),
        ]))->postJson("/api/workspaces/{$wsId}/journals/{$repay2JournalId}/reverse", [
            'reversal_date' => '2026-12-16',
            'reason' => 'Transfer pelunasan gagal kliring',
        ])->assertCreated();

        $afterReverse = $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsId}/liabilities/{$liabilityId}")
            ->assertOk();
        $this->assertSame('6000000.00', $afterReverse->json('liability.outstanding_amount'));
        $this->assertSame(LiabilityStatus::ACTIVE->value, $afterReverse->json('liability.status'));

        // Audit trail records are created
        $this->assertTrue(LiabilityAuditEvent::query()->where('liability_id', $liabilityId)->where('event_type', LiabilityAuditEventType::LIABILITY_REPAID->value)->exists());
    }

    public function test_rbac_viewer_is_read_only_and_workspace_isolation_is_enforced(): void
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
        $otherAssetCoa = Account::query()->create([
            'workspace_id' => $otherWs->id,
            'code' => '1201',
            'name' => 'Aset Lain',
            'account_type' => AccountType::ASSET,
            'normal_balance' => NormalBalance::DEBIT,
            'is_active' => true,
            'is_system' => false,
        ]);

        // Cross-workspace COA cannot be referenced
        $this->loginAs($f['owner']);
        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/assets", [
            'asset_code' => 'AST-XWS',
            'name' => 'Aset Lintas Workspace',
            'asset_category' => 'EQUIPMENT',
            'asset_coa_id' => $otherAssetCoa->id,
        ])->assertStatus(422);

        $createdAsset = $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/assets", [
            'asset_code' => 'AST-RBAC-1',
            'name' => 'Peralatan Kantor',
            'asset_category' => 'EQUIPMENT',
            'asset_coa_id' => $f['fixedAssetCoa']->id,
        ])->assertCreated();
        $assetId = $createdAsset->json('asset.id');

        $this->assertTrue(AssetAuditEvent::query()->where('asset_id', $assetId)->where('event_type', AssetAuditEventType::ASSET_CREATED->value)->exists());

        // VIEWER can read but cannot mutate
        $this->loginAs($f['viewer']);
        $this->withHeaders($this->spaHeaders())->getJson("/api/workspaces/{$wsId}/assets")->assertOk();
        $this->withHeaders($this->spaHeaders())->getJson("/api/workspaces/{$wsId}/liabilities")->assertOk();
        $this->withHeaders($this->spaHeaders())->postJson("/api/workspaces/{$wsId}/assets", [
            'asset_code' => 'AST-DENY',
            'name' => 'Ditolak',
            'asset_category' => 'OTHER',
            'asset_coa_id' => $f['fixedAssetCoa']->id,
        ])->assertForbidden();
        $this->withHeaders($this->spaHeaders())->putJson("/api/workspaces/{$wsId}/assets/{$assetId}", [
            'name' => 'Edit Ditolak',
        ])->assertForbidden();

        // Other workspace user cannot view workspace's assets or liabilities
        $this->loginAs($otherUser);
        $this->withHeaders($this->spaHeaders())->getJson("/api/workspaces/{$wsId}/assets")->assertForbidden();
        $this->withHeaders($this->spaHeaders())->getJson("/api/workspaces/{$wsId}/assets/{$assetId}")->assertForbidden();
        $this->withHeaders($this->spaHeaders())->getJson("/api/workspaces/{$wsId}/liabilities")->assertForbidden();
    }
}
