<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\CategoryType;
use App\Enums\NormalBalance;
use App\Enums\WorkspaceRole;
use App\Enums\WorkspaceType;
use App\Models\Account;
use App\Models\Category;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CategoryTest extends TestCase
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
            'name' => 'Workspace Categories',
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

    public function test_unauthenticated_requests_to_category_endpoints_are_rejected(): void
    {
        $workspaceId = (string) Str::uuid();
        $categoryId = (string) Str::uuid();

        $this->getJson("/api/workspaces/{$workspaceId}/categories")->assertUnauthorized();
        $this->postJson("/api/workspaces/{$workspaceId}/categories", [])->assertUnauthorized();
        $this->getJson("/api/workspaces/{$workspaceId}/categories/{$categoryId}")->assertUnauthorized();
        $this->putJson("/api/workspaces/{$workspaceId}/categories/{$categoryId}", [])->assertUnauthorized();
        $this->deleteJson("/api/workspaces/{$workspaceId}/categories/{$categoryId}")->assertUnauthorized();
    }

    public function test_owner_and_admin_can_perform_full_category_crud(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $workspaceId = $ctx['workspace']->id;

        $expenseCoa = Account::query()->create([
            'workspace_id' => $workspaceId,
            'code' => '5100',
            'name' => 'Beban Konsumsi',
            'account_type' => AccountType::EXPENSE,
            'normal_balance' => NormalBalance::DEBIT,
        ]);

        foreach ([$ctx['owner'], $ctx['admin']] as $index => $actor) {
            $this->loginAs($actor);

            $createResponse = $this->withHeaders($this->spaHeaders())
                ->postJson("/api/workspaces/{$workspaceId}/categories", [
                    'name' => 'Makan & Minum '.$index,
                    'type' => 'EXPENSE',
                    'linked_coa_id' => $expenseCoa->id,
                    'description' => 'Pengeluaran konsumsi harian',
                    'is_active' => true,
                ]);

            $createResponse->assertCreated()
                ->assertJsonPath('message', 'Kategori berhasil dibuat.')
                ->assertJsonPath('category.type', 'EXPENSE')
                ->assertJsonPath('category.linked_coa_id', $expenseCoa->id)
                ->assertJsonPath('category.linked_coa.code', '5100')
                ->assertJsonPath('category.is_active', true);

            $categoryId = (string) $createResponse->json('category.id');
            $this->assertTrue(Str::isUuid($categoryId));

            $this->withHeaders($this->spaHeaders())
                ->getJson("/api/workspaces/{$workspaceId}/categories/{$categoryId}")
                ->assertOk()
                ->assertJsonPath('category.id', $categoryId);

            $this->withHeaders($this->spaHeaders())
                ->putJson("/api/workspaces/{$workspaceId}/categories/{$categoryId}", [
                    'name' => 'Konsumsi Diperbarui '.$index,
                    'is_active' => false,
                    'linked_coa_id' => null,
                ])
                ->assertOk()
                ->assertJsonPath('message', 'Kategori berhasil diperbarui.')
                ->assertJsonPath('category.name', 'Konsumsi Diperbarui '.$index)
                ->assertJsonPath('category.is_active', false)
                ->assertJsonPath('category.linked_coa_id', null);

            $this->withHeaders($this->spaHeaders())
                ->deleteJson("/api/workspaces/{$workspaceId}/categories/{$categoryId}")
                ->assertOk()
                ->assertJsonPath('message', 'Kategori berhasil dihapus.');

            $this->assertDatabaseMissing('categories', ['id' => $categoryId]);
        }
    }

    public function test_member_and_viewer_can_view_categories_but_cannot_mutate(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $workspaceId = $ctx['workspace']->id;

        $category = Category::query()->create([
            'workspace_id' => $workspaceId,
            'name' => 'Gaji Bulanan',
            'type' => CategoryType::INCOME,
            'is_active' => true,
        ]);

        foreach ([$ctx['member'], $ctx['viewer']] as $readOnlyUser) {
            $this->loginAs($readOnlyUser);

            $this->withHeaders($this->spaHeaders())
                ->getJson("/api/workspaces/{$workspaceId}/categories")
                ->assertOk()
                ->assertJsonCount(1, 'categories');

            $this->withHeaders($this->spaHeaders())
                ->getJson("/api/workspaces/{$workspaceId}/categories/{$category->id}")
                ->assertOk()
                ->assertJsonPath('category.id', $category->id);

            $this->withHeaders($this->spaHeaders())
                ->postJson("/api/workspaces/{$workspaceId}/categories", [
                    'name' => 'Bonus',
                    'type' => 'INCOME',
                ])
                ->assertForbidden();

            $this->withHeaders($this->spaHeaders())
                ->putJson("/api/workspaces/{$workspaceId}/categories/{$category->id}", [
                    'name' => 'Ilegal',
                ])
                ->assertForbidden();

            $this->withHeaders($this->spaHeaders())
                ->deleteJson("/api/workspaces/{$workspaceId}/categories/{$category->id}")
                ->assertForbidden();
        }
    }

    public function test_category_to_coa_compatibility_and_workspace_validation(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $workspaceId = $ctx['workspace']->id;

        $assetCoa = Account::query()->create([
            'workspace_id' => $workspaceId,
            'code' => '1100',
            'name' => 'Kas',
            'account_type' => AccountType::ASSET,
            'normal_balance' => NormalBalance::DEBIT,
        ]);
        $incomeCoa = Account::query()->create([
            'workspace_id' => $workspaceId,
            'code' => '4100',
            'name' => 'Pendapatan Gaji',
            'account_type' => AccountType::INCOME,
            'normal_balance' => NormalBalance::CREDIT,
        ]);
        $expenseCoa = Account::query()->create([
            'workspace_id' => $workspaceId,
            'code' => '5100',
            'name' => 'Beban Transportasi',
            'account_type' => AccountType::EXPENSE,
            'normal_balance' => NormalBalance::DEBIT,
        ]);

        // Other workspace COA
        $otherWs = Workspace::query()->create([
            'name' => 'Workspace Lain',
            'type' => WorkspaceType::PERSONAL,
            'owner_id' => $ctx['owner']->id,
        ]);
        $foreignIncomeCoa = Account::query()->create([
            'workspace_id' => $otherWs->id,
            'code' => '4100',
            'name' => 'Pendapatan Asing',
            'account_type' => AccountType::INCOME,
            'normal_balance' => NormalBalance::CREDIT,
        ]);

        $this->loginAs($ctx['owner']);

        // INCOME category cannot link to EXPENSE or ASSET COA
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/categories", [
                'name' => 'Gaji',
                'type' => 'INCOME',
                'linked_coa_id' => $expenseCoa->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['linked_coa_id']);

        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/categories", [
                'name' => 'Gaji',
                'type' => 'INCOME',
                'linked_coa_id' => $assetCoa->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['linked_coa_id']);

        // EXPENSE category cannot link to INCOME COA
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/categories", [
                'name' => 'Bensin',
                'type' => 'EXPENSE',
                'linked_coa_id' => $incomeCoa->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['linked_coa_id']);

        // Category cannot link to COA in another workspace
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/categories", [
                'name' => 'Gaji Asing',
                'type' => 'INCOME',
                'linked_coa_id' => $foreignIncomeCoa->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['linked_coa_id']);

        // Compatible links succeed
        $incomeCategory = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/categories", [
                'name' => 'Gaji Utama',
                'type' => 'INCOME',
                'linked_coa_id' => $incomeCoa->id,
            ])
            ->assertCreated()
            ->json('category');

        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/categories", [
                'name' => 'Transportasi',
                'type' => 'EXPENSE',
                'linked_coa_id' => $expenseCoa->id,
            ])
            ->assertCreated();

        // Linked COA cannot have its account_type changed to an incompatible type
        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$workspaceId}/accounts/{$incomeCoa->id}", [
                'account_type' => 'LIABILITY',
                'normal_balance' => 'CREDIT',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_type']);

        // Linked COA cannot be deleted while linked to category
        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$workspaceId}/accounts/{$incomeCoa->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account']);

        // Updating category type when still linked to INCOME COA must fail
        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$workspaceId}/categories/{$incomeCategory['id']}", [
                'type' => 'EXPENSE',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['linked_coa_id']);
    }

    public function test_duplicate_category_name_constraints(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $workspaceId = $ctx['workspace']->id;

        $otherWs = Workspace::query()->create([
            'name' => 'Workspace Lain',
            'type' => WorkspaceType::PERSONAL,
            'owner_id' => $ctx['owner']->id,
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $otherWs->id,
            'user_id' => $ctx['owner']->id,
            'role' => WorkspaceRole::OWNER,
            'joined_at' => now(),
        ]);

        $this->loginAs($ctx['owner']);

        $created = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/categories", [
                'name' => 'Lain-lain',
                'type' => 'INCOME',
            ])
            ->assertCreated()
            ->json('category');

        // Duplicate name + same type + same workspace rejected (case-insensitive)
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/categories", [
                'name' => 'lain-lain',
                'type' => 'INCOME',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        // Same name + DIFFERENT type + same workspace allowed
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/categories", [
                'name' => 'Lain-lain',
                'type' => 'EXPENSE',
            ])
            ->assertCreated();

        // Same name + same type + DIFFERENT workspace allowed
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$otherWs->id}/categories", [
                'name' => 'Lain-lain',
                'type' => 'INCOME',
            ])
            ->assertCreated();

        // Updating self keeping same name succeeds
        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$workspaceId}/categories/{$created['id']}", [
                'name' => 'Lain-lain',
                'description' => 'Catatan',
            ])
            ->assertOk();
    }

    public function test_category_parent_child_hierarchy_type_matching_and_circular_prevention(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $workspaceId = $ctx['workspace']->id;
        $this->loginAs($ctx['owner']);

        $incomeParent = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/categories", [
                'name' => 'Penghasilan Kerja',
                'type' => 'INCOME',
            ])
            ->assertCreated()
            ->json('category');

        $expenseParent = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/categories", [
                'name' => 'Rumah Tangga',
                'type' => 'EXPENSE',
            ])
            ->assertCreated()
            ->json('category');

        // Child with different type from parent is rejected
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/categories", [
                'name' => 'Listrik',
                'type' => 'EXPENSE',
                'parent_id' => $incomeParent['id'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id']);

        // Valid hierarchy
        $child = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/categories", [
                'name' => 'Tagihan Utilitas',
                'type' => 'EXPENSE',
                'parent_id' => $expenseParent['id'],
            ])
            ->assertCreated()
            ->json('category');

        $grandChild = $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/categories", [
                'name' => 'Token PLN',
                'type' => 'EXPENSE',
                'parent_id' => $child['id'],
            ])
            ->assertCreated()
            ->json('category');

        // Self-parent rejected
        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$workspaceId}/categories/{$expenseParent['id']}", [
                'parent_id' => $expenseParent['id'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id']);

        // Circular hierarchy rejected
        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$workspaceId}/categories/{$expenseParent['id']}", [
                'parent_id' => $grandChild['id'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id']);

        // Changing parent type while it has children is rejected
        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$workspaceId}/categories/{$expenseParent['id']}", [
                'type' => 'INCOME',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type']);

        // Deleting category with children is rejected
        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$workspaceId}/categories/{$expenseParent['id']}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category']);

        // Tree listing for EXPENSE
        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/categories?type=EXPENSE&tree=true")
            ->assertOk()
            ->assertJsonCount(1, 'categories')
            ->assertJsonPath('categories.0.id', $expenseParent['id'])
            ->assertJsonPath('categories.0.children.0.id', $child['id'])
            ->assertJsonPath('categories.0.children.0.children.0.id', $grandChild['id']);
    }

    public function test_category_search_filters_and_pagination(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $workspaceId = $ctx['workspace']->id;

        Category::query()->create([
            'workspace_id' => $workspaceId,
            'name' => 'Belanja Bulanan',
            'type' => CategoryType::EXPENSE,
            'is_active' => true,
        ]);
        Category::query()->create([
            'workspace_id' => $workspaceId,
            'name' => 'Belanja Elektronik',
            'type' => CategoryType::EXPENSE,
            'is_active' => false,
        ]);
        Category::query()->create([
            'workspace_id' => $workspaceId,
            'name' => 'Dividen Saham',
            'type' => CategoryType::INCOME,
            'is_active' => true,
        ]);

        $this->loginAs($ctx['viewer']);

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/categories?search=belanja&is_active=true")
            ->assertOk()
            ->assertJsonCount(1, 'categories')
            ->assertJsonPath('categories.0.name', 'Belanja Bulanan');

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/categories?type=INCOME")
            ->assertOk()
            ->assertJsonCount(1, 'categories')
            ->assertJsonPath('categories.0.name', 'Dividen Saham');

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/categories?per_page=2&page=2")
            ->assertOk()
            ->assertJsonCount(1, 'categories')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.current_page', 2);
    }

    public function test_category_cross_workspace_isolation_is_enforced(): void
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

        $categoryB = Category::query()->create([
            'workspace_id' => $wsB->id,
            'name' => 'Kategori Rahasia B',
            'type' => CategoryType::EXPENSE,
        ]);

        $this->loginAs($ctxA['owner']);

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsB->id}/categories")
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$wsB->id}/categories", [
                'name' => 'Ilegal',
                'type' => 'EXPENSE',
            ])
            ->assertForbidden();

        // Cross-workspace category ID on Workspace A URL -> 404
        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$ctxA['workspace']->id}/categories/{$categoryB->id}")
            ->assertNotFound();

        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$ctxA['workspace']->id}/categories/{$categoryB->id}", [
                'name' => 'Hijack',
            ])
            ->assertNotFound();

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$ctxA['workspace']->id}/categories/{$categoryB->id}")
            ->assertNotFound();

        // Using Workspace B category as parent_id in Workspace A -> 422
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$ctxA['workspace']->id}/categories", [
                'name' => 'Sub Kategori',
                'type' => 'EXPENSE',
                'parent_id' => $categoryB->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id']);
    }
}
