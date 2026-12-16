<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\NormalBalance;
use App\Enums\WorkspaceRole;
use App\Enums\WorkspaceType;
use App\Models\Account;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ChartOfAccountsTest extends TestCase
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
            'name' => 'Workspace COA',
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

    public function test_unauthenticated_requests_to_coa_endpoints_are_rejected(): void
    {
        $workspaceId = (string) Str::uuid();
        $accountId = (string) Str::uuid();

        $this->getJson("/api/workspaces/{$workspaceId}/accounts")->assertUnauthorized();
        $this->postJson("/api/workspaces/{$workspaceId}/accounts", [])->assertUnauthorized();
        $this->getJson("/api/workspaces/{$workspaceId}/accounts/{$accountId}")->assertUnauthorized();
        $this->putJson("/api/workspaces/{$workspaceId}/accounts/{$accountId}", [])->assertUnauthorized();
        $this->deleteJson("/api/workspaces/{$workspaceId}/accounts/{$accountId}")->assertUnauthorized();
    }

    public function test_owner_and_admin_can_perform_full_coa_crud(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $workspaceId = $ctx['workspace']->id;

        foreach ([$ctx['owner'], $ctx['admin']] as $index => $actor) {
            $this->loginAs($actor);
            $code = '110'.($index + 1);

            $createResponse = $this->withHeaders($this->spaHeaders())
                ->postJson("/api/workspaces/{$workspaceId}/accounts", [
                    'code' => $code,
                    'name' => 'Kas Tunai '.$index,
                    'account_type' => 'ASSET',
                    'normal_balance' => 'DEBIT',
                    'description' => 'Akun kas operasional',
                    'is_active' => true,
                ]);

            $createResponse->assertCreated()
                ->assertJsonPath('message', 'Akun berhasil dibuat.')
                ->assertJsonPath('account.code', $code)
                ->assertJsonPath('account.account_type', 'ASSET')
                ->assertJsonPath('account.normal_balance', 'DEBIT')
                ->assertJsonPath('account.is_active', true)
                ->assertJsonPath('account.is_system', false);

            $accountId = (string) $createResponse->json('account.id');
            $this->assertTrue(Str::isUuid($accountId));

            $this->withHeaders($this->spaHeaders())
                ->getJson("/api/workspaces/{$workspaceId}/accounts/{$accountId}")
                ->assertOk()
                ->assertJsonPath('account.id', $accountId)
                ->assertJsonPath('account.name', 'Kas Tunai '.$index);

            $this->withHeaders($this->spaHeaders())
                ->putJson("/api/workspaces/{$workspaceId}/accounts/{$accountId}", [
                    'name' => 'Kas Utama '.$index,
                    'is_active' => false,
                ])
                ->assertOk()
                ->assertJsonPath('message', 'Akun berhasil diperbarui.')
                ->assertJsonPath('account.name', 'Kas Utama '.$index)
                ->assertJsonPath('account.is_active', false);

            $this->withHeaders($this->spaHeaders())
                ->deleteJson("/api/workspaces/{$workspaceId}/accounts/{$accountId}")
                ->assertOk()
                ->assertJsonPath('message', 'Akun berhasil dihapus.');

            $this->assertDatabaseMissing('accounts', ['id' => $accountId]);
        }
    }

    public function test_member_and_viewer_can_view_coa_but_cannot_mutate(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $workspaceId = $ctx['workspace']->id;

        $account = Account::query()->create([
            'workspace_id' => $workspaceId,
            'code' => '1000',
            'name' => 'Kas',
            'account_type' => AccountType::ASSET,
            'normal_balance' => NormalBalance::DEBIT,
            'is_active' => true,
            'is_system' => false,
        ]);

        foreach ([$ctx['member'], $ctx['viewer']] as $readOnlyUser) {
            $this->loginAs($readOnlyUser);

            $this->withHeaders($this->spaHeaders())
                ->getJson("/api/workspaces/{$workspaceId}/accounts")
                ->assertOk()
                ->assertJsonCount(1, 'accounts');

            $this->withHeaders($this->spaHeaders())
                ->getJson("/api/workspaces/{$workspaceId}/accounts/{$account->id}")
                ->assertOk()
                ->assertJsonPath('account.id', $account->id);

            $this->withHeaders($this->spaHeaders())
                ->postJson("/api/workspaces/{$workspaceId}/accounts", [
                    'code' => '2000',
                    'name' => 'Utang',
                    'account_type' => 'LIABILITY',
                    'normal_balance' => 'CREDIT',
                ])
                ->assertForbidden();

            $this->withHeaders($this->spaHeaders())
                ->putJson("/api/workspaces/{$workspaceId}/accounts/{$account->id}", [
                    'name' => 'Ilegal',
                ])
                ->assertForbidden();

            $this->withHeaders($this->spaHeaders())
                ->deleteJson("/api/workspaces/{$workspaceId}/accounts/{$account->id}")
                ->assertForbidden();
        }
    }

    public function test_account_type_and_normal_balance_validation(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $workspaceId = $ctx['workspace']->id;
        $this->loginAs($ctx['owner']);

        // Invalid enum values
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/accounts", [
                'code' => '9000',
                'name' => 'Invalid',
                'account_type' => 'INVALID_TYPE',
                'normal_balance' => 'UNKNOWN',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_type', 'normal_balance']);

        // Valid pairings must succeed
        $validPairings = [
            ['1001', 'ASSET', 'DEBIT'],
            ['2001', 'LIABILITY', 'CREDIT'],
            ['3001', 'EQUITY', 'CREDIT'],
            ['4001', 'INCOME', 'CREDIT'],
            ['5001', 'EXPENSE', 'DEBIT'],
        ];

        foreach ($validPairings as [$code, $type, $balance]) {
            $this->withHeaders($this->spaHeaders())
                ->postJson("/api/workspaces/{$workspaceId}/accounts", [
                    'code' => $code,
                    'name' => "Akun {$type}",
                    'account_type' => $type,
                    'normal_balance' => $balance,
                ])
                ->assertCreated();
        }

        // Mismatched pairings must fail
        $invalidPairings = [
            ['ASSET', 'CREDIT'],
            ['EXPENSE', 'CREDIT'],
            ['LIABILITY', 'DEBIT'],
            ['EQUITY', 'DEBIT'],
            ['INCOME', 'DEBIT'],
        ];

        foreach ($invalidPairings as $idx => [$type, $wrongBalance]) {
            $this->withHeaders($this->spaHeaders())
                ->postJson("/api/workspaces/{$workspaceId}/accounts", [
                    'code' => '800'.$idx,
                    'name' => "Salah {$type}",
                    'account_type' => $type,
                    'normal_balance' => $wrongBalance,
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['normal_balance']);
        }

        // Updating account_type without updating normal_balance to match must fail
        $assetAccount = Account::query()->where('workspace_id', $workspaceId)->where('code', '1001')->firstOrFail();

        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$workspaceId}/accounts/{$assetAccount->id}", [
                'account_type' => 'LIABILITY',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['normal_balance']);

        // Updating both account_type and normal_balance coherently succeeds
        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$workspaceId}/accounts/{$assetAccount->id}", [
                'account_type' => 'LIABILITY',
                'normal_balance' => 'CREDIT',
            ])
            ->assertOk()
            ->assertJsonPath('account.account_type', 'LIABILITY')
            ->assertJsonPath('account.normal_balance', 'CREDIT');
    }

    public function test_duplicate_account_code_is_rejected_within_same_workspace_but_allowed_across_workspaces(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $workspaceId = $ctx['workspace']->id;

        $otherWorkspace = Workspace::query()->create([
            'name' => 'Workspace Kedua',
            'type' => WorkspaceType::PERSONAL,
            'owner_id' => $ctx['owner']->id,
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $otherWorkspace->id,
            'user_id' => $ctx['owner']->id,
            'role' => WorkspaceRole::OWNER,
            'joined_at' => now(),
        ]);

        $this->loginAs($ctx['owner']);

        $first = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/accounts", [
                'code' => 'AST-100',
                'name' => 'Kas',
                'account_type' => 'ASSET',
                'normal_balance' => 'DEBIT',
            ])
            ->assertCreated();

        // Exact & case-insensitive duplicate in same workspace rejected
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/accounts", [
                'code' => 'AST-100',
                'name' => 'Kas Duplikat',
                'account_type' => 'ASSET',
                'normal_balance' => 'DEBIT',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);

        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/accounts", [
                'code' => 'ast-100',
                'name' => 'Kas Huruf Kecil',
                'account_type' => 'ASSET',
                'normal_balance' => 'DEBIT',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);

        // Updating self keeping same code succeeds
        $firstId = (string) $first->json('account.id');
        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$workspaceId}/accounts/{$firstId}", [
                'code' => 'AST-100',
                'name' => 'Kas Diperbarui',
            ])
            ->assertOk();

        // Same code in another workspace succeeds
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$otherWorkspace->id}/accounts", [
                'code' => 'AST-100',
                'name' => 'Kas Workspace Lain',
                'account_type' => 'ASSET',
                'normal_balance' => 'DEBIT',
            ])
            ->assertCreated();
    }

    public function test_coa_hierarchy_and_circular_prevention(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $workspaceId = $ctx['workspace']->id;
        $this->loginAs($ctx['owner']);

        $root = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/accounts", [
                'code' => '1000',
                'name' => 'Aset',
                'account_type' => 'ASSET',
                'normal_balance' => 'DEBIT',
            ])
            ->assertCreated()
            ->json('account');

        $child = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/accounts", [
                'code' => '1100',
                'name' => 'Kas & Bank',
                'account_type' => 'ASSET',
                'normal_balance' => 'DEBIT',
                'parent_id' => $root['id'],
            ])
            ->assertCreated()
            ->json('account');

        $grandChild = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/accounts", [
                'code' => '1101',
                'name' => 'Bank BCA',
                'account_type' => 'ASSET',
                'normal_balance' => 'DEBIT',
                'parent_id' => $child['id'],
            ])
            ->assertCreated()
            ->json('account');

        // Self-parent rejected
        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$workspaceId}/accounts/{$root['id']}", [
                'parent_id' => $root['id'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id']);

        // Circular hierarchy (root -> child -> grandChild -> root) rejected
        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$workspaceId}/accounts/{$root['id']}", [
                'parent_id' => $grandChild['id'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id']);

        // Tree listing returns nested hierarchy
        $treeResponse = $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/accounts?tree=true")
            ->assertOk()
            ->assertJsonCount(1, 'accounts')
            ->assertJsonPath('accounts.0.id', $root['id'])
            ->assertJsonPath('accounts.0.children.0.id', $child['id'])
            ->assertJsonPath('accounts.0.children.0.children.0.id', $grandChild['id']);

        $this->assertTrue((bool) $treeResponse->json('meta.tree'));
    }

    public function test_invalid_deletion_of_system_account_or_account_with_children(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $workspaceId = $ctx['workspace']->id;

        $systemAccount = Account::query()->create([
            'workspace_id' => $workspaceId,
            'code' => '3999',
            'name' => 'Saldo Laba Ditahan',
            'account_type' => AccountType::EQUITY,
            'normal_balance' => NormalBalance::CREDIT,
            'is_active' => true,
            'is_system' => true,
        ]);

        $parentAccount = Account::query()->create([
            'workspace_id' => $workspaceId,
            'code' => '1000',
            'name' => 'Aset Lancar',
            'account_type' => AccountType::ASSET,
            'normal_balance' => NormalBalance::DEBIT,
            'is_active' => true,
            'is_system' => false,
        ]);

        $childAccount = Account::query()->create([
            'workspace_id' => $workspaceId,
            'code' => '1100',
            'name' => 'Kas',
            'account_type' => AccountType::ASSET,
            'normal_balance' => NormalBalance::DEBIT,
            'parent_id' => $parentAccount->id,
            'is_active' => true,
            'is_system' => false,
        ]);

        $this->loginAs($ctx['owner']);

        // System account cannot be deleted
        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$workspaceId}/accounts/{$systemAccount->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account']);

        // Parent account with children cannot be deleted
        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$workspaceId}/accounts/{$parentAccount->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account']);

        // Once child is deleted, parent can be deleted
        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$workspaceId}/accounts/{$childAccount->id}")
            ->assertOk();

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$workspaceId}/accounts/{$parentAccount->id}")
            ->assertOk();
    }

    public function test_coa_search_filters_and_pagination(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $workspaceId = $ctx['workspace']->id;

        Account::query()->create([
            'workspace_id' => $workspaceId,
            'code' => '1101',
            'name' => 'Bank Mandiri',
            'account_type' => AccountType::ASSET,
            'normal_balance' => NormalBalance::DEBIT,
            'is_active' => true,
        ]);
        Account::query()->create([
            'workspace_id' => $workspaceId,
            'code' => '1102',
            'name' => 'Dompet Digital',
            'account_type' => AccountType::ASSET,
            'normal_balance' => NormalBalance::DEBIT,
            'is_active' => false,
        ]);
        Account::query()->create([
            'workspace_id' => $workspaceId,
            'code' => '5101',
            'name' => 'Beban Internet',
            'account_type' => AccountType::EXPENSE,
            'normal_balance' => NormalBalance::DEBIT,
            'is_active' => true,
        ]);

        $this->loginAs($ctx['viewer']);

        // Search by name
        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/accounts?search=mandiri")
            ->assertOk()
            ->assertJsonCount(1, 'accounts')
            ->assertJsonPath('accounts.0.code', '1101');

        // Search by code
        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/accounts?search=5101")
            ->assertOk()
            ->assertJsonCount(1, 'accounts')
            ->assertJsonPath('accounts.0.name', 'Beban Internet');

        // Filter by account_type and is_active
        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/accounts?account_type=ASSET&is_active=false")
            ->assertOk()
            ->assertJsonCount(1, 'accounts')
            ->assertJsonPath('accounts.0.code', '1102');

        // Pagination
        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/accounts?per_page=2&page=2")
            ->assertOk()
            ->assertJsonCount(1, 'accounts')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 3);
    }

    public function test_coa_cross_workspace_isolation_is_enforced(): void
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

        $accountB = Account::query()->create([
            'workspace_id' => $wsB->id,
            'code' => '1000',
            'name' => 'Kas Rahasia B',
            'account_type' => AccountType::ASSET,
            'normal_balance' => NormalBalance::DEBIT,
        ]);

        $this->loginAs($ctxA['owner']);

        // Direct access to Workspace B endpoints is forbidden
        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsB->id}/accounts")
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$wsB->id}/accounts", [
                'code' => '1111',
                'name' => 'Hack',
                'account_type' => 'ASSET',
                'normal_balance' => 'DEBIT',
            ])
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsB->id}/accounts/{$accountB->id}")
            ->assertForbidden();

        // Referencing Workspace B account under Workspace A URL returns 404
        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$ctxA['workspace']->id}/accounts/{$accountB->id}")
            ->assertNotFound();

        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$ctxA['workspace']->id}/accounts/{$accountB->id}", ['name' => 'Hijack'])
            ->assertNotFound();

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$ctxA['workspace']->id}/accounts/{$accountB->id}")
            ->assertNotFound();

        // Using Workspace B account as parent_id in Workspace A is rejected
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$ctxA['workspace']->id}/accounts", [
                'code' => '1200',
                'name' => 'Sub Kas',
                'account_type' => 'ASSET',
                'normal_balance' => 'DEBIT',
                'parent_id' => $accountB->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id']);
    }
}
