<?php

namespace Tests\Feature;

use App\Enums\PaymentMethodType;
use App\Enums\WorkspaceRole;
use App\Enums\WorkspaceType;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\MasterDataUsageChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentMethodTest extends TestCase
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
            'name' => 'Workspace Payment Methods',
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

    public function test_unauthenticated_requests_to_payment_method_endpoints_are_rejected(): void
    {
        $workspaceId = (string) Str::uuid();
        $methodId = (string) Str::uuid();

        $this->getJson("/api/workspaces/{$workspaceId}/payment-methods")->assertUnauthorized();
        $this->postJson("/api/workspaces/{$workspaceId}/payment-methods", [])->assertUnauthorized();
        $this->getJson("/api/workspaces/{$workspaceId}/payment-methods/{$methodId}")->assertUnauthorized();
        $this->putJson("/api/workspaces/{$workspaceId}/payment-methods/{$methodId}", [])->assertUnauthorized();
        $this->deleteJson("/api/workspaces/{$workspaceId}/payment-methods/{$methodId}")->assertUnauthorized();
    }

    public function test_owner_and_admin_can_perform_full_payment_method_crud(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $workspaceId = $ctx['workspace']->id;

        foreach ([$ctx['owner'], $ctx['admin']] as $index => $actor) {
            $this->loginAs($actor);

            $createResponse = $this->withHeaders($this->spaHeaders())
                ->postJson("/api/workspaces/{$workspaceId}/payment-methods", [
                    'name' => 'Transfer Bank '.$index,
                    'method_type' => 'BANK_TRANSFER',
                    'description' => 'Transfer antar bank',
                    'is_active' => true,
                ]);

            $createResponse->assertCreated()
                ->assertJsonPath('message', 'Metode pembayaran berhasil dibuat.')
                ->assertJsonPath('payment_method.method_type', 'BANK_TRANSFER')
                ->assertJsonPath('payment_method.is_active', true);

            $methodId = (string) $createResponse->json('payment_method.id');
            $this->assertTrue(Str::isUuid($methodId));

            $this->withHeaders($this->spaHeaders())
                ->getJson("/api/workspaces/{$workspaceId}/payment-methods/{$methodId}")
                ->assertOk()
                ->assertJsonPath('payment_method.id', $methodId);

            $this->withHeaders($this->spaHeaders())
                ->putJson("/api/workspaces/{$workspaceId}/payment-methods/{$methodId}", [
                    'name' => 'QRIS '.$index,
                    'method_type' => 'E_WALLET',
                    'is_active' => false,
                ])
                ->assertOk()
                ->assertJsonPath('message', 'Metode pembayaran berhasil diperbarui.')
                ->assertJsonPath('payment_method.method_type', 'E_WALLET')
                ->assertJsonPath('payment_method.is_active', false);

            $this->withHeaders($this->spaHeaders())
                ->deleteJson("/api/workspaces/{$workspaceId}/payment-methods/{$methodId}")
                ->assertOk()
                ->assertJsonPath('message', 'Metode pembayaran berhasil dihapus.');

            $this->assertDatabaseMissing('payment_methods', ['id' => $methodId]);
        }
    }

    public function test_payment_method_validation_uniqueness_and_credential_prohibition(): void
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

        // Missing/invalid fields
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/payment-methods", [
                'name' => '',
                'method_type' => 'BITCOIN',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'method_type']);

        // Sensitive credentials prohibited
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/payment-methods", [
                'name' => 'Kartu Kredit',
                'method_type' => 'CREDIT_CARD',
                'card_number' => '4111111111111111',
                'pin' => '123456',
                'cvv' => '123',
                'password' => 'secret',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['card_number', 'pin', 'cvv', 'password']);

        // Valid types
        foreach (['CASH', 'BANK_TRANSFER', 'DEBIT_CARD', 'CREDIT_CARD', 'E_WALLET', 'OTHER'] as $type) {
            $this->withHeaders($this->spaHeaders())
                ->postJson("/api/workspaces/{$workspaceId}/payment-methods", [
                    'name' => 'Metode '.$type,
                    'method_type' => $type,
                ])
                ->assertCreated();
        }

        // Duplicate (workspace_id, method_type, name) rejected (case-insensitive)
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/payment-methods", [
                'name' => 'metode cash',
                'method_type' => 'CASH',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        // Same name with different type allowed
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/payment-methods", [
                'name' => 'Metode CASH',
                'method_type' => 'OTHER',
            ])
            ->assertCreated();

        // Same name and type in different workspace allowed
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$otherWs->id}/payment-methods", [
                'name' => 'Metode CASH',
                'method_type' => 'CASH',
            ])
            ->assertCreated();
    }

    public function test_member_and_viewer_can_view_payment_methods_but_cannot_mutate(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $method = PaymentMethod::query()->create([
            'workspace_id' => $ctx['workspace']->id,
            'name' => 'Tunai',
            'method_type' => PaymentMethodType::CASH,
        ]);

        foreach ([$ctx['member'], $ctx['viewer']] as $readOnlyUser) {
            $this->loginAs($readOnlyUser);

            $this->withHeaders($this->spaHeaders())
                ->getJson("/api/workspaces/{$ctx['workspace']->id}/payment-methods")
                ->assertOk()
                ->assertJsonCount(1, 'payment_methods');

            $this->withHeaders($this->spaHeaders())
                ->getJson("/api/workspaces/{$ctx['workspace']->id}/payment-methods/{$method->id}")
                ->assertOk()
                ->assertJsonPath('payment_method.id', $method->id);

            $this->withHeaders($this->spaHeaders())
                ->postJson("/api/workspaces/{$ctx['workspace']->id}/payment-methods", [
                    'name' => 'Ilegal',
                    'method_type' => 'CASH',
                ])
                ->assertForbidden();

            $this->withHeaders($this->spaHeaders())
                ->putJson("/api/workspaces/{$ctx['workspace']->id}/payment-methods/{$method->id}", [
                    'name' => 'Ilegal',
                ])
                ->assertForbidden();

            $this->withHeaders($this->spaHeaders())
                ->deleteJson("/api/workspaces/{$ctx['workspace']->id}/payment-methods/{$method->id}")
                ->assertForbidden();
        }
    }

    public function test_payment_method_search_filters_and_pagination(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $workspaceId = $ctx['workspace']->id;

        PaymentMethod::query()->create([
            'workspace_id' => $workspaceId,
            'name' => 'QRIS BCA',
            'method_type' => PaymentMethodType::E_WALLET,
            'is_active' => true,
        ]);
        PaymentMethod::query()->create([
            'workspace_id' => $workspaceId,
            'name' => 'Kartu Debit Lama',
            'method_type' => PaymentMethodType::DEBIT_CARD,
            'is_active' => false,
        ]);
        PaymentMethod::query()->create([
            'workspace_id' => $workspaceId,
            'name' => 'Uang Tunai',
            'method_type' => PaymentMethodType::CASH,
            'is_active' => true,
        ]);

        $this->loginAs($ctx['viewer']);

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/payment-methods?search=qris")
            ->assertOk()
            ->assertJsonCount(1, 'payment_methods')
            ->assertJsonPath('payment_methods.0.name', 'QRIS BCA');

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/payment-methods?method_type=DEBIT_CARD&is_active=false")
            ->assertOk()
            ->assertJsonCount(1, 'payment_methods')
            ->assertJsonPath('payment_methods.0.name', 'Kartu Debit Lama');

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/payment-methods?per_page=2&page=2")
            ->assertOk()
            ->assertJsonCount(1, 'payment_methods')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.current_page', 2);
    }

    public function test_payment_method_cross_workspace_isolation_and_deletion_guard(): void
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

        $methodB = PaymentMethod::query()->create([
            'workspace_id' => $wsB->id,
            'name' => 'Metode B',
            'method_type' => PaymentMethodType::CASH,
        ]);

        $this->loginAs($ctxA['owner']);

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsB->id}/payment-methods")
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$ctxA['workspace']->id}/payment-methods/{$methodB->id}")
            ->assertNotFound();

        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$ctxA['workspace']->id}/payment-methods/{$methodB->id}", ['name' => 'Hijack'])
            ->assertNotFound();

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$ctxA['workspace']->id}/payment-methods/{$methodB->id}")
            ->assertNotFound();
    }

    public function test_payment_method_deletion_is_blocked_when_referenced_by_transactions(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $method = PaymentMethod::query()->create([
            'workspace_id' => $ctx['workspace']->id,
            'name' => 'Metode A',
            'method_type' => PaymentMethodType::CASH,
        ]);

        $this->loginAs($ctx['owner']);

        $this->mock(MasterDataUsageChecker::class, function ($mock): void {
            $mock->shouldReceive('isPaymentMethodUsed')->once()->andReturn(true);
        });

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$ctx['workspace']->id}/payment-methods/{$method->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment_method']);

        $this->assertDatabaseHas('payment_methods', ['id' => $method->id]);
    }
}
