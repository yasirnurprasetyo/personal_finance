<?php

namespace Tests\Feature;

use App\Enums\WorkspaceRole;
use App\Enums\WorkspaceType;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkspaceRbacTest extends TestCase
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
     *     ownerMember: WorkspaceMember,
     *     admin: User,
     *     adminMember: WorkspaceMember,
     *     member: User,
     *     memberRecord: WorkspaceMember,
     *     viewer: User,
     *     viewerMember: WorkspaceMember
     * }
     */
    private function createWorkspaceWithAllRoles(): array
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $viewer = User::factory()->create();

        $workspace = Workspace::query()->create([
            'name' => 'Workspace RBAC',
            'type' => WorkspaceType::SHARED,
            'owner_id' => $owner->id,
        ]);

        $ownerMember = WorkspaceMember::query()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $owner->id,
            'role' => WorkspaceRole::OWNER,
            'joined_at' => now(),
        ]);

        $adminMember = WorkspaceMember::query()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $admin->id,
            'role' => WorkspaceRole::ADMIN,
            'joined_at' => now(),
        ]);

        $memberRecord = WorkspaceMember::query()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $member->id,
            'role' => WorkspaceRole::MEMBER,
            'joined_at' => now(),
        ]);

        $viewerMember = WorkspaceMember::query()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $viewer->id,
            'role' => WorkspaceRole::VIEWER,
            'joined_at' => now(),
        ]);

        return compact(
            'workspace',
            'owner',
            'ownerMember',
            'admin',
            'adminMember',
            'member',
            'memberRecord',
            'viewer',
            'viewerMember',
        );
    }

    public function test_unauthenticated_requests_to_rbac_endpoints_are_rejected(): void
    {
        $workspaceId = (string) Str::uuid();
        $memberId = (string) Str::uuid();

        $this->getJson("/api/workspaces/{$workspaceId}/members")->assertUnauthorized();
        $this->patchJson("/api/workspaces/{$workspaceId}/members/{$memberId}", ['role' => 'ADMIN'])->assertUnauthorized();
        $this->deleteJson("/api/workspaces/{$workspaceId}/members/{$memberId}")->assertUnauthorized();
        $this->postJson("/api/workspaces/{$workspaceId}/transfer-ownership", ['target_user_id' => (string) Str::uuid()])->assertUnauthorized();
    }

    public function test_owner_can_view_change_roles_and_remove_members_but_cannot_remove_or_demote_self(): void
    {
        $ctx = $this->createWorkspaceWithAllRoles();
        $this->loginAs($ctx['owner']);

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$ctx['workspace']->id}/members")
            ->assertOk()
            ->assertJsonCount(4, 'members');

        // OWNER ubah MEMBER menjadi ADMIN
        $this->withHeaders($this->spaHeaders())
            ->patchJson("/api/workspaces/{$ctx['workspace']->id}/members/{$ctx['memberRecord']->id}", [
                'role' => 'ADMIN',
            ])
            ->assertOk()
            ->assertJsonPath('member.role', 'ADMIN');

        // OWNER tidak boleh menurunkan rolenya sendiri atau menghapus dirinya sendiri sebagai satu-satunya OWNER
        $this->withHeaders($this->spaHeaders())
            ->patchJson("/api/workspaces/{$ctx['workspace']->id}/members/{$ctx['ownerMember']->id}", [
                'role' => 'ADMIN',
            ])
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$ctx['workspace']->id}/members/{$ctx['ownerMember']->id}")
            ->assertForbidden();

        // OWNER tidak boleh menetapkan OWNER lewat endpoint ubah role biasa (harus via transfer ownership)
        $this->withHeaders($this->spaHeaders())
            ->patchJson("/api/workspaces/{$ctx['workspace']->id}/members/{$ctx['viewerMember']->id}", [
                'role' => 'OWNER',
            ])
            ->assertForbidden();

        // OWNER dapat menghapus VIEWER
        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$ctx['workspace']->id}/members/{$ctx['viewerMember']->id}")
            ->assertOk();

        $this->assertDatabaseMissing('workspace_members', ['id' => $ctx['viewerMember']->id]);
    }

    public function test_owner_can_atomically_transfer_ownership_to_existing_member(): void
    {
        $ctx = $this->createWorkspaceWithAllRoles();
        $outsider = User::factory()->create();

        $this->loginAs($ctx['owner']);

        // Tidak boleh transfer ke user yang bukan anggota workspace
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$ctx['workspace']->id}/transfer-ownership", [
                'target_user_id' => $outsider->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['target_user_id']);

        // Transfer ke member aktif
        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$ctx['workspace']->id}/transfer-ownership", [
                'target_user_id' => $ctx['member']->id,
            ])
            ->assertOk()
            ->assertJsonPath('workspace.owner_id', $ctx['member']->id)
            ->assertJsonPath('workspace.is_owner', false)
            ->assertJsonPath('workspace.current_user_role', 'ADMIN');

        $this->assertDatabaseHas('workspaces', [
            'id' => $ctx['workspace']->id,
            'owner_id' => $ctx['member']->id,
        ]);

        $this->assertDatabaseHas('workspace_members', [
            'id' => $ctx['ownerMember']->id,
            'role' => 'ADMIN',
        ]);

        $this->assertDatabaseHas('workspace_members', [
            'id' => $ctx['memberRecord']->id,
            'role' => 'OWNER',
        ]);

        $ownerCount = WorkspaceMember::query()
            ->where('workspace_id', $ctx['workspace']->id)
            ->where('role', WorkspaceRole::OWNER)
            ->count();

        $this->assertSame(1, $ownerCount);
    }

    public function test_admin_permissions_and_restrictions(): void
    {
        $ctx = $this->createWorkspaceWithAllRoles();
        $anotherAdmin = User::factory()->create();
        $anotherAdminMember = WorkspaceMember::query()->create([
            'workspace_id' => $ctx['workspace']->id,
            'user_id' => $anotherAdmin->id,
            'role' => WorkspaceRole::ADMIN,
            'joined_at' => now(),
        ]);

        $this->loginAs($ctx['admin']);

        // ADMIN dapat melihat daftar anggota dan mengubah pengaturan workspace
        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$ctx['workspace']->id}/members")
            ->assertOk()
            ->assertJsonCount(5, 'members');

        $this->withHeaders($this->spaHeaders())
            ->patchJson("/api/workspaces/{$ctx['workspace']->id}", ['name' => 'Diubah Admin'])
            ->assertOk();

        // ADMIN dapat mengelola role MEMBER <-> VIEWER
        $this->withHeaders($this->spaHeaders())
            ->patchJson("/api/workspaces/{$ctx['workspace']->id}/members/{$ctx['memberRecord']->id}", [
                'role' => 'VIEWER',
            ])
            ->assertOk()
            ->assertJsonPath('member.role', 'VIEWER');

        // ADMIN tidak boleh mengangkat role menjadi OWNER atau ADMIN
        $this->withHeaders($this->spaHeaders())
            ->patchJson("/api/workspaces/{$ctx['workspace']->id}/members/{$ctx['memberRecord']->id}", [
                'role' => 'OWNER',
            ])
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->patchJson("/api/workspaces/{$ctx['workspace']->id}/members/{$ctx['memberRecord']->id}", [
                'role' => 'ADMIN',
            ])
            ->assertForbidden();

        // ADMIN tidak boleh mengubah role atau menghapus OWNER maupun ADMIN lain
        $this->withHeaders($this->spaHeaders())
            ->patchJson("/api/workspaces/{$ctx['workspace']->id}/members/{$ctx['ownerMember']->id}", [
                'role' => 'MEMBER',
            ])
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$ctx['workspace']->id}/members/{$ctx['ownerMember']->id}")
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->patchJson("/api/workspaces/{$ctx['workspace']->id}/members/{$anotherAdminMember->id}", [
                'role' => 'MEMBER',
            ])
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$ctx['workspace']->id}/members/{$anotherAdminMember->id}")
            ->assertForbidden();

        // ADMIN tidak boleh menghapus workspace atau transfer kepemilikan
        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$ctx['workspace']->id}")
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->postJson("/api/workspaces/{$ctx['workspace']->id}/transfer-ownership", [
                'target_user_id' => $ctx['member']->id,
            ])
            ->assertForbidden();

        // ADMIN boleh menghapus MEMBER/VIEWER
        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$ctx['workspace']->id}/members/{$ctx['viewerMember']->id}")
            ->assertOk();
    }

    public function test_member_and_viewer_cannot_manage_members_roles_or_ownership(): void
    {
        $ctx = $this->createWorkspaceWithAllRoles();

        foreach ([$ctx['member'], $ctx['viewer']] as $restrictedUser) {
            $this->loginAs($restrictedUser);

            $this->withHeaders($this->spaHeaders())
                ->getJson("/api/workspaces/{$ctx['workspace']->id}/members")
                ->assertForbidden();

            $this->withHeaders($this->spaHeaders())
                ->patchJson("/api/workspaces/{$ctx['workspace']->id}/members/{$ctx['viewerMember']->id}", [
                    'role' => 'ADMIN',
                ])
                ->assertForbidden();

            $this->withHeaders($this->spaHeaders())
                ->deleteJson("/api/workspaces/{$ctx['workspace']->id}/members/{$ctx['viewerMember']->id}")
                ->assertForbidden();

            $this->withHeaders($this->spaHeaders())
                ->postJson("/api/workspaces/{$ctx['workspace']->id}/transfer-ownership", [
                    'target_user_id' => $restrictedUser->id,
                ])
                ->assertForbidden();

            // Tidak boleh menaikkan rolenya sendiri
            $selfMember = $ctx['workspace']->memberFor($restrictedUser);
            $this->assertNotNull($selfMember);

            $this->withHeaders($this->spaHeaders())
                ->patchJson("/api/workspaces/{$ctx['workspace']->id}/members/{$selfMember->id}", [
                    'role' => 'OWNER',
                ])
                ->assertForbidden();

            $this->withHeaders($this->spaHeaders())
                ->patchJson("/api/workspaces/{$ctx['workspace']->id}", ['name' => 'Ilegal'])
                ->assertForbidden();
        }
    }

    public function test_cross_workspace_isolation_prevents_managing_members_of_another_workspace(): void
    {
        $ctxA = $this->createWorkspaceWithAllRoles();

        $ownerB = User::factory()->create();
        $wsB = Workspace::query()->create([
            'name' => 'Workspace B',
            'type' => WorkspaceType::PERSONAL,
            'owner_id' => $ownerB->id,
        ]);
        $ownerBMember = WorkspaceMember::query()->create([
            'workspace_id' => $wsB->id,
            'user_id' => $ownerB->id,
            'role' => WorkspaceRole::OWNER,
            'joined_at' => now(),
        ]);

        // Owner workspace A mencoba mengelola member milik workspace B
        $this->loginAs($ctxA['owner']);

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$wsB->id}/members")
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->patchJson("/api/workspaces/{$wsB->id}/members/{$ownerBMember->id}", ['role' => 'VIEWER'])
            ->assertForbidden();

        // Owner workspace A mengirim ID member workspace B pada URL workspace A -> 404
        $this->withHeaders($this->spaHeaders())
            ->patchJson("/api/workspaces/{$ctxA['workspace']->id}/members/{$ownerBMember->id}", ['role' => 'MEMBER'])
            ->assertNotFound();

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$ctxA['workspace']->id}/members/{$ownerBMember->id}")
            ->assertNotFound();
    }

    public function test_user_can_hold_different_roles_in_different_workspaces(): void
    {
        $user = User::factory()->create();
        $otherOwner = User::factory()->create();

        $wsOwned = Workspace::query()->create([
            'name' => 'Owned WS',
            'type' => WorkspaceType::PERSONAL,
            'owner_id' => $user->id,
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $wsOwned->id,
            'user_id' => $user->id,
            'role' => WorkspaceRole::OWNER,
            'joined_at' => now(),
        ]);

        $wsViewer = Workspace::query()->create([
            'name' => 'Viewer WS',
            'type' => WorkspaceType::FAMILY,
            'owner_id' => $otherOwner->id,
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $wsViewer->id,
            'user_id' => $otherOwner->id,
            'role' => WorkspaceRole::OWNER,
            'joined_at' => now(),
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $wsViewer->id,
            'user_id' => $user->id,
            'role' => WorkspaceRole::VIEWER,
            'joined_at' => now(),
        ]);

        $this->assertTrue($user->can('delete', $wsOwned));
        $this->assertFalse($user->can('delete', $wsViewer));
        $this->assertTrue($user->can('manageFinancialRecords', $wsOwned));
        $this->assertFalse($user->can('manageFinancialRecords', $wsViewer));
        $this->assertTrue($user->can('readFinancialRecords', $wsViewer));
    }
}
