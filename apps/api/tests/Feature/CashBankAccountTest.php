<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\CashBankAccountType;
use App\Enums\WorkspaceRole;
use App\Enums\WorkspaceType;
use App\Models\Account;
use App\Models\CashBankAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\MasterDataUsageChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CashBankAccountTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function spaHeaders(): array
    {
        return [
            'Origin' => 'http://localhost:3000',
            'Referer' => 'http://localhost:3000',
        ];
    }

    private function loginAs(User $user): void
    {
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
     *     viewer: User
     * }
     */
    private function createWorkspaceWithRoles(): array
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $viewer = User::factory()->create();

        $workspace = Workspace::query()->create([
            'name' => 'Workspace Cash Bank',
            'type' => WorkspaceType::SHARED,
            'owner_id' => $owner->id,
        ]);

        WorkspaceMember::query()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $owner->id,
            'role' => WorkspaceRole::OWNER,
            'joined_at' => now(),
        ]);

        WorkspaceMember::query()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $admin->id,
            'role' => WorkspaceRole::ADMIN,
            'joined_at' => now(),
        ]);

        WorkspaceMember::query()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $member->id,
            'role' => WorkspaceRole::MEMBER,
            'joined_at' => now(),
        ]);

        WorkspaceMember::query()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $viewer->id,
            'role' => WorkspaceRole::VIEWER,
            'joined_at' => now(),
        ]);

        return compact('workspace', 'owner', 'admin', 'member', 'viewer');
    }

    private function createCoaAccount(Workspace $workspace, string $code, AccountType $type = AccountType::ASSET): Account
    {
        return Account::query()->create([
            'workspace_id' => $workspace->id,
            'code' => $code,
            'name' => 'Akun '.$code,
            'account_type' => $type,
            'normal_balance' => $type->expectedNormalBalance(),
            'is_active' => true,
        ]);
    }

    public function test_unauthenticated_requests_to_cash_bank_endpoints_are_rejected(): void
    {
        $workspaceId = (string) Str::uuid();
        $accountId = (string) Str::uuid();

        $this->getJson("/api/workspaces/{$workspaceId}/cash-bank")->assertUnauthorized();
        $this->postJson("/api/workspaces/{$workspaceId}/cash-bank", [])->assertUnauthorized();
        $this->getJson("/api/workspaces/{$workspaceId}/cash-bank/{$accountId}")->assertUnauthorized();
        $this->putJson("/api/workspaces/{$workspaceId}/cash-bank/{$accountId}", [])->assertUnauthorized();
        $this->deleteJson("/api/workspaces/{$workspaceId}/cash-bank/{$accountId}")->assertUnauthorized();
    }

    public function test_owner_and_admin_can_perform_crud_and_account_number_is_masked(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $workspace = $ctx['workspace'];

        foreach ([$ctx['owner'], $ctx['admin']] as $index => $actor) {
            $coa = $this->createCoaAccount($workspace, '110'.($index + 1));
            $fullNumber = '12345678901'.$index;

            $this->loginAs($actor);

            $createResponse = $this->withHeaders($this->spaHeaders())
                ->postJson("/api/workspaces/{$workspace->id}/cash-bank", [
                    'linked_coa_id' => $coa->id,
                    'name' => 'BCA Utama '.$index,
                    'account_type' => 'BANK',
                    'institution_name' => 'Bank Central Asia',
                    'account_number' => $fullNumber,
                    'description' => 'Rekening operasional',
                    'is_active' => true,
                ]);

            $createResponse->assertCreated()
                ->assertJsonPath('message', 'Akun Kas & Bank berhasil dibuat.')
                ->assertJsonPath('cash_bank_account.linked_coa_id', $coa->id)
                ->assertJsonPath('cash_bank_account.account_type', 'BANK')
                ->assertJsonPath('cash_bank_account.account_number', '****'.substr($fullNumber, -4))
                ->assertJsonPath('cash_bank_account.has_account_number', true)
                ->assertJsonMissing(['balance', 'current_balance']);

            $this->assertStringNotContainsString($fullNumber, $createResponse->getContent());

            $cashBankId = (string) $createResponse->json('cash_bank_account.id');
            $this->assertTrue(Str::isUuid($cashBankId));

            $showResponse = $this->withHeaders($this->spaHeaders())
                ->getJson("/api/workspaces/{$workspace->id}/cash-bank/{$cashBankId}")
                ->assertOk()
                ->assertJsonPath('cash_bank_account.account_number', '****'.substr($fullNumber, -4));
            $this->assertStringNotContainsString($fullNumber, $showResponse->getContent());

            $listResponse = $this->withHeaders($this->spaHeaders())
                ->getJson("/api/workspaces/{$workspace->id}/cash-bank")
                ->assertOk();
            $this->assertStringNotContainsString($fullNumber, $listResponse->getContent());

            // Update & deactivate
            $this->withHeaders($this->spaHeaders())
                ->putJson("/api/workspaces/{$workspace->id}/cash-bank/{$cashBankId}", [
                    'name' => 'Dompet Utama '.$index,
                    'account_type' => 'E_WALLET',
                    'account_number' => null,
                    'is_active' => false,
                ])
                ->assertOk()
                ->assertJsonPath('message', 'Akun Kas & Bank berhasil diperbarui.')
                ->assertJsonPath('cash_bank_account.account_type', 'E_WALLET')
                ->assertJsonPath('cash_bank_account.account_number', null)
                ->assertJsonPath('cash_bank_account.has_account_number', false)
                ->assertJsonPath('cash_bank_account.is_active', false);

            // Delete removes Cash & Bank without cascade-deleting linked COA
            $this->withHeaders($this->spaHeaders())
                ->deleteJson("/api/workspaces/{$workspace->id}/cash-bank/{$cashBankId}")
                ->assertOk()
                ->assertJsonPath('message', 'Akun Kas & Bank berhasil dihapus.');

            $this->assertDatabaseMissing('cash_bank_accounts', ['id' => $cashBankId]);
            $this->assertDatabaseHas('accounts', ['id' => $coa->id]);
        }
    }

    public function test_cash_bank_validates_coa_type_workspace_ownership_duplicate_coa_and_no_manual_balance(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $workspace = $ctx['workspace'];

        $assetCoa1 = $this->createCoaAccount($workspace, '1101', AccountType::ASSET);
        $assetCoa2 = $this->createCoaAccount($workspace, '1102', AccountType::ASSET);
        $liabilityCoa = $this->createCoaAccount($workspace, '2101', AccountType::LIABILITY);
        $expenseCoa = $this->createCoaAccount($workspace, '5101', AccountType::EXPENSE);

        $otherWs = Workspace::query()->create([
            'name' => 'Workspace Lain',
            'type' => WorkspaceType::PERSONAL,
            'owner_id' => $ctx['owner']->id,
        ]);
        $foreignAssetCoa = $this->createCoaAccount($otherWs, '1101', AccountType::ASSET);

        $this->loginAs($ctx['owner']);

        // Non-ASSET COA rejected
        foreach ([$liabilityCoa, $expenseCoa] as $nonAsset) {
            $this->withHeaders($this->spaHeaders())
                ->postJson("/api/workspaces/{$workspace->id}/cash-bank", [
                    'linked_coa_id' => $nonAsset->id,
                    'name' => 'Akun Salah Tipe',
                    'account_type' => 'BANK',
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['linked_coa_id']);
        }

        // Foreign workspace COA rejected
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/cash-bank", [
                'linked_coa_id' => $foreignAssetCoa->id,
                'name' => 'Kas Asing',
                'account_type' => 'CASH',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['linked_coa_id']);

        // Manual balance rejected
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/cash-bank", [
                'linked_coa_id' => $assetCoa1->id,
                'name' => 'Kas Tunai',
                'account_type' => 'CASH',
                'current_balance' => 1000000,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['current_balance']);

        // Valid creation
        $first = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/cash-bank", [
                'linked_coa_id' => $assetCoa1->id,
                'name' => 'Kas Tunai',
                'account_type' => 'CASH',
            ])
            ->assertCreated()
            ->json('cash_bank_account');

        // Duplicate linked_coa_id prevented
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/cash-bank", [
                'linked_coa_id' => $assetCoa1->id,
                'name' => 'Kas Ganda',
                'account_type' => 'CASH',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['linked_coa_id']);

        // Second Cash & Bank linked to second ASSET COA succeeds
        $second = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspace->id}/cash-bank", [
                'linked_coa_id' => $assetCoa2->id,
                'name' => 'GoPay',
                'account_type' => 'E_WALLET',
            ])
            ->assertCreated()
            ->json('cash_bank_account');

        // Updating second to reuse first's COA is rejected
        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$workspace->id}/cash-bank/{$second['id']}", [
                'linked_coa_id' => $assetCoa1->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['linked_coa_id']);

        // Updating first keeping its own COA succeeds
        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$workspace->id}/cash-bank/{$first['id']}", [
                'linked_coa_id' => $assetCoa1->id,
                'name' => 'Kas Kecil',
            ])
            ->assertOk();

        // Deleting or changing type of linked COA while Cash & Bank exists is rejected
        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$workspace->id}/accounts/{$assetCoa1->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account']);

        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$workspace->id}/accounts/{$assetCoa1->id}", [
                'account_type' => 'LIABILITY',
                'normal_balance' => 'CREDIT',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_type']);
    }

    public function test_member_and_viewer_can_view_cash_bank_but_cannot_mutate(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $coa = $this->createCoaAccount($ctx['workspace'], '1101');

        $cashBank = CashBankAccount::query()->create([
            'workspace_id' => $ctx['workspace']->id,
            'linked_coa_id' => $coa->id,
            'name' => 'Kas Operasional',
            'account_type' => CashBankAccountType::CASH,
            'is_active' => true,
        ]);

        $coa2 = $this->createCoaAccount($ctx['workspace'], '1102');

        foreach ([$ctx['member'], $ctx['viewer']] as $readOnlyUser) {
            $this->loginAs($readOnlyUser);

            $this->withHeaders($this->spaHeaders())
                ->getJson("/api/workspaces/{$ctx['workspace']->id}/cash-bank")
                ->assertOk()
                ->assertJsonCount(1, 'cash_bank_accounts');

            $this->withHeaders($this->spaHeaders())
                ->getJson("/api/workspaces/{$ctx['workspace']->id}/cash-bank/{$cashBank->id}")
                ->assertOk()
                ->assertJsonPath('cash_bank_account.id', $cashBank->id);

            $this->withHeaders($this->spaHeaders())
                ->postJson("/api/workspaces/{$ctx['workspace']->id}/cash-bank", [
                    'linked_coa_id' => $coa2->id,
                    'name' => 'Ilegal',
                    'account_type' => 'CASH',
                ])
                ->assertForbidden();

            $this->withHeaders($this->spaHeaders())
                ->putJson("/api/workspaces/{$ctx['workspace']->id}/cash-bank/{$cashBank->id}", [
                    'name' => 'Ilegal',
                ])
                ->assertForbidden();

            $this->withHeaders($this->spaHeaders())
                ->deleteJson("/api/workspaces/{$ctx['workspace']->id}/cash-bank/{$cashBank->id}")
                ->assertForbidden();
        }
    }

    public function test_cash_bank_search_filters_and_pagination(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $workspace = $ctx['workspace'];

        $coa1 = $this->createCoaAccount($workspace, '1101');
        $coa2 = $this->createCoaAccount($workspace, '1102');
        $coa3 = $this->createCoaAccount($workspace, '1103');

        CashBankAccount::query()->create([
            'workspace_id' => $workspace->id,
            'linked_coa_id' => $coa1->id,
            'name' => 'Tabungan Mandiri',
            'account_type' => CashBankAccountType::BANK,
            'institution_name' => 'Bank Mandiri',
            'is_active' => true,
        ]);
        CashBankAccount::query()->create([
            'workspace_id' => $workspace->id,
            'linked_coa_id' => $coa2->id,
            'name' => 'OVO Lama',
            'account_type' => CashBankAccountType::E_WALLET,
            'institution_name' => 'OVO',
            'is_active' => false,
        ]);
        CashBankAccount::query()->create([
            'workspace_id' => $workspace->id,
            'linked_coa_id' => $coa3->id,
            'name' => 'Brankas Kantor',
            'account_type' => CashBankAccountType::CASH,
            'is_active' => true,
        ]);

        $this->loginAs($ctx['viewer']);

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspace->id}/cash-bank?search=mandiri")
            ->assertOk()
            ->assertJsonCount(1, 'cash_bank_accounts')
            ->assertJsonPath('cash_bank_accounts.0.name', 'Tabungan Mandiri');

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspace->id}/cash-bank?account_type=E_WALLET&is_active=false")
            ->assertOk()
            ->assertJsonCount(1, 'cash_bank_accounts')
            ->assertJsonPath('cash_bank_accounts.0.name', 'OVO Lama');

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspace->id}/cash-bank?per_page=2&page=2")
            ->assertOk()
            ->assertJsonCount(1, 'cash_bank_accounts')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.current_page', 2);
    }

    public function test_cash_bank_cross_workspace_isolation_and_deletion_guard(): void
    {
        $ctxA = $this->createWorkspaceWithRoles();

        $ownerB = User::factory()->create();
        $wsB = Workspace::query()->create([
            'name' => 'Workspace B',
            'type' => WorkspaceType::PERSONAL,
            'owner_id' => $ownerB->id,
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $wsB->id,
            'user_id' => $ownerB->id,
            'role' => WorkspaceRole::OWNER,
            'joined_at' => now(),
        ]);

        $coaB = $this->createCoaAccount($wsB, '1101');
        $cashBankB = CashBankAccount::query()->create([
            'workspace_id' => $wsB->id,
            'linked_coa_id' => $coaB->id,
            'name' => 'Kas B',
            'account_type' => CashBankAccountType::CASH,
        ]);

        $this->loginAs($ctxA['owner']);

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsB->id}/cash-bank")
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$ctxA['workspace']->id}/cash-bank/{$cashBankB->id}")
            ->assertNotFound();

        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$ctxA['workspace']->id}/cash-bank/{$cashBankB->id}", ['name' => 'Hijack'])
            ->assertNotFound();

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$ctxA['workspace']->id}/cash-bank/{$cashBankB->id}")
            ->assertNotFound();
    }

    public function test_cash_bank_deletion_is_blocked_when_referenced_by_transactions(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $coa = $this->createCoaAccount($ctx['workspace'], '1101');
        $cashBank = CashBankAccount::query()->create([
            'workspace_id' => $ctx['workspace']->id,
            'linked_coa_id' => $coa->id,
            'name' => 'Kas A',
            'account_type' => CashBankAccountType::CASH,
        ]);

        $this->loginAs($ctx['owner']);

        $this->mock(MasterDataUsageChecker::class, function ($mock): void {
            $mock->shouldReceive('isCashBankAccountUsed')->once()->andReturn(true);
        });

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$ctx['workspace']->id}/cash-bank/{$cashBank->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cash_bank']);

        $this->assertDatabaseHas('cash_bank_accounts', ['id' => $cashBank->id]);
    }
}
