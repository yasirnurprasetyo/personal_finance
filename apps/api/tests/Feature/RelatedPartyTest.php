<?php

namespace Tests\Feature;

use App\Enums\PartyType;
use App\Enums\WorkspaceRole;
use App\Enums\WorkspaceType;
use App\Models\RelatedParty;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\MasterDataUsageChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RelatedPartyTest extends TestCase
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
            'name' => 'Workspace Parties',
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

    public function test_unauthenticated_requests_to_party_endpoints_are_rejected(): void
    {
        $workspaceId = (string) Str::uuid();
        $partyId = (string) Str::uuid();

        $this->getJson("/api/workspaces/{$workspaceId}/parties")->assertUnauthorized();
        $this->postJson("/api/workspaces/{$workspaceId}/parties", [])->assertUnauthorized();
        $this->getJson("/api/workspaces/{$workspaceId}/parties/{$partyId}")->assertUnauthorized();
        $this->putJson("/api/workspaces/{$workspaceId}/parties/{$partyId}", [])->assertUnauthorized();
        $this->deleteJson("/api/workspaces/{$workspaceId}/parties/{$partyId}")->assertUnauthorized();
    }

    public function test_owner_and_admin_can_perform_full_related_party_crud(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $workspaceId = $ctx['workspace']->id;

        foreach ([$ctx['owner'], $ctx['admin']] as $index => $actor) {
            $this->loginAs($actor);

            $createResponse = $this->withHeaders($this->spaHeaders())
                ->postJson("/api/workspaces/{$workspaceId}/parties", [
                    'name' => 'PT Maju Jaya '.$index,
                    'party_type' => 'SUPPLIER',
                    'email' => "supplier{$index}@example.com",
                    'phone' => '08123456789',
                    'address' => 'Jl. Sudirman No. 10',
                    'notes' => 'Pemasok alat tulis',
                    'is_active' => true,
                ]);

            $createResponse->assertCreated()
                ->assertJsonPath('message', 'Pihak terkait berhasil dibuat.')
                ->assertJsonPath('party.party_type', 'SUPPLIER')
                ->assertJsonPath('party.email', "supplier{$index}@example.com")
                ->assertJsonPath('party.is_active', true);

            $partyId = (string) $createResponse->json('party.id');
            $this->assertTrue(Str::isUuid($partyId));

            $this->withHeaders($this->spaHeaders())
                ->getJson("/api/workspaces/{$workspaceId}/parties/{$partyId}")
                ->assertOk()
                ->assertJsonPath('party.id', $partyId);

            $this->withHeaders($this->spaHeaders())
                ->putJson("/api/workspaces/{$workspaceId}/parties/{$partyId}", [
                    'name' => 'CV Maju Bersama '.$index,
                    'party_type' => 'CUSTOMER',
                    'is_active' => false,
                ])
                ->assertOk()
                ->assertJsonPath('message', 'Pihak terkait berhasil diperbarui.')
                ->assertJsonPath('party.party_type', 'CUSTOMER')
                ->assertJsonPath('party.is_active', false);

            $this->withHeaders($this->spaHeaders())
                ->deleteJson("/api/workspaces/{$workspaceId}/parties/{$partyId}")
                ->assertOk()
                ->assertJsonPath('message', 'Pihak terkait berhasil dihapus.');

            $this->assertDatabaseMissing('related_parties', ['id' => $partyId]);
        }
    }

    public function test_related_party_validation(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $workspaceId = $ctx['workspace']->id;
        $this->loginAs($ctx['owner']);

        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$workspaceId}/parties", [
                'name' => '',
                'party_type' => 'INVALID_PARTY',
                'email' => 'not-an-email',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'party_type', 'email']);

        // All valid types with nullable email
        foreach (['CUSTOMER', 'SUPPLIER', 'EMPLOYEE', 'OTHER'] as $type) {
            $this->withHeaders($this->spaHeaders())
                ->postJson("/api/workspaces/{$workspaceId}/parties", [
                    'name' => 'Pihak '.$type,
                    'party_type' => $type,
                    'email' => null,
                ])
                ->assertCreated();
        }
    }

    public function test_member_and_viewer_can_view_parties_but_cannot_mutate(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $party = RelatedParty::query()->create([
            'workspace_id' => $ctx['workspace']->id,
            'name' => 'Budi Santoso',
            'party_type' => PartyType::EMPLOYEE,
        ]);

        foreach ([$ctx['member'], $ctx['viewer']] as $readOnlyUser) {
            $this->loginAs($readOnlyUser);

            $this->withHeaders($this->spaHeaders())
                ->getJson("/api/workspaces/{$ctx['workspace']->id}/parties")
                ->assertOk()
                ->assertJsonCount(1, 'parties');

            $this->withHeaders($this->spaHeaders())
                ->getJson("/api/workspaces/{$ctx['workspace']->id}/parties/{$party->id}")
                ->assertOk()
                ->assertJsonPath('party.id', $party->id);

            $this->withHeaders($this->spaHeaders())
                ->postJson("/api/workspaces/{$ctx['workspace']->id}/parties", [
                    'name' => 'Ilegal',
                    'party_type' => 'OTHER',
                ])
                ->assertForbidden();

            $this->withHeaders($this->spaHeaders())
                ->putJson("/api/workspaces/{$ctx['workspace']->id}/parties/{$party->id}", [
                    'name' => 'Ilegal',
                ])
                ->assertForbidden();

            $this->withHeaders($this->spaHeaders())
                ->deleteJson("/api/workspaces/{$ctx['workspace']->id}/parties/{$party->id}")
                ->assertForbidden();
        }
    }

    public function test_related_party_search_filters_and_pagination(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $workspaceId = $ctx['workspace']->id;

        RelatedParty::query()->create([
            'workspace_id' => $workspaceId,
            'name' => 'Andi Pratama',
            'party_type' => PartyType::CUSTOMER,
            'is_active' => true,
        ]);
        RelatedParty::query()->create([
            'workspace_id' => $workspaceId,
            'name' => 'Toko Berkah',
            'party_type' => PartyType::SUPPLIER,
            'is_active' => false,
        ]);
        RelatedParty::query()->create([
            'workspace_id' => $workspaceId,
            'name' => 'Siti Aminah',
            'party_type' => PartyType::EMPLOYEE,
            'is_active' => true,
        ]);

        $this->loginAs($ctx['viewer']);

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/parties?search=andi")
            ->assertOk()
            ->assertJsonCount(1, 'parties')
            ->assertJsonPath('parties.0.name', 'Andi Pratama');

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/parties?party_type=SUPPLIER&is_active=false")
            ->assertOk()
            ->assertJsonCount(1, 'parties')
            ->assertJsonPath('parties.0.name', 'Toko Berkah');

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspaceId}/parties?per_page=2&page=2")
            ->assertOk()
            ->assertJsonCount(1, 'parties')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.current_page', 2);
    }

    public function test_related_party_cross_workspace_isolation_and_deletion_guard(): void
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

        $partyB = RelatedParty::query()->create([
            'workspace_id' => $wsB->id,
            'name' => 'Klien B',
            'party_type' => PartyType::CUSTOMER,
        ]);

        $this->loginAs($ctxA['owner']);

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsB->id}/parties")
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$ctxA['workspace']->id}/parties/{$partyB->id}")
            ->assertNotFound();

        $this->withHeaders($this->spaHeaders())
            ->putJson("/api/workspaces/{$ctxA['workspace']->id}/parties/{$partyB->id}", ['name' => 'Hijack'])
            ->assertNotFound();

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$ctxA['workspace']->id}/parties/{$partyB->id}")
            ->assertNotFound();
    }

    public function test_related_party_deletion_is_blocked_when_referenced_by_transactions(): void
    {
        $ctx = $this->createWorkspaceWithRoles();
        $party = RelatedParty::query()->create([
            'workspace_id' => $ctx['workspace']->id,
            'name' => 'Klien A',
            'party_type' => PartyType::CUSTOMER,
        ]);

        $this->loginAs($ctx['owner']);

        $this->mock(MasterDataUsageChecker::class, function ($mock): void {
            $mock->shouldReceive('isRelatedPartyUsed')->once()->andReturn(true);
        });

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$ctx['workspace']->id}/parties/{$party->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['party']);

        $this->assertDatabaseHas('related_parties', ['id' => $party->id]);
    }
}
