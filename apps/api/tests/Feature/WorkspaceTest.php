<?php

namespace Tests\Feature;

use App\Enums\WorkspaceType;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkspaceTest extends TestCase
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

    private function loginUser(User $user): void
    {
        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'password',
            ])
            ->assertOk();
    }

    public function test_unauthenticated_requests_to_workspace_endpoints_are_rejected(): void
    {
        $fakeId = (string) Str::uuid();

        $this->getJson('/api/workspaces')->assertUnauthorized();
        $this->postJson('/api/workspaces', ['name' => 'Test', 'type' => 'PERSONAL'])->assertUnauthorized();
        $this->getJson('/api/workspaces/current')->assertUnauthorized();
        $this->getJson("/api/workspaces/{$fakeId}")->assertUnauthorized();
        $this->patchJson("/api/workspaces/{$fakeId}", ['name' => 'Edit'])->assertUnauthorized();
        $this->deleteJson("/api/workspaces/{$fakeId}")->assertUnauthorized();
    }

    public function test_user_can_create_personal_family_and_shared_workspaces_with_automatic_owner_membership(): void
    {
        $user = User::factory()->create();
        $this->loginUser($user);

        foreach ([
            ['name' => 'Keuangan Pribadi', 'type' => 'PERSONAL', 'description' => 'Catatan pribadi'],
            ['name' => 'Kas Keluarga', 'type' => 'FAMILY', 'description' => null],
            ['name' => 'Dana Bersama', 'type' => 'SHARED', 'description' => 'Proyek kolaborasi'],
        ] as $payload) {
            $response = $this->withHeaders($this->spaHeaders())
                ->postJson('/api/workspaces', $payload);

            $response->assertCreated()
                ->assertJson([
                    'message' => 'Workspace berhasil dibuat.',
                    'workspace' => [
                        'name' => $payload['name'],
                        'type' => $payload['type'],
                        'owner_id' => $user->id,
                        'is_owner' => true,
                    ],
                ]);

            $workspaceId = (string) $response->json('workspace.id');
            $this->assertTrue(Str::isUuid($workspaceId));

            $this->assertDatabaseHas('workspace_members', [
                'workspace_id' => $workspaceId,
                'user_id' => $user->id,
            ]);
        }

        $this->assertSame(3, Workspace::query()->forMember($user)->count());
    }

    public function test_workspace_creation_validates_required_fields_and_type(): void
    {
        $user = User::factory()->create();
        $this->loginUser($user);

        $response = $this->withHeaders($this->spaHeaders())
            ->postJson('/api/workspaces', [
                'name' => '',
                'type' => 'INVALID_TYPE',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'type']);
    }

    public function test_workspace_listing_is_isolated_to_member_workspaces_only(): void
    {
        $ownerA = User::factory()->create();
        $ownerB = User::factory()->create();

        $wsA = Workspace::query()->create([
            'name' => 'Workspace A',
            'type' => WorkspaceType::PERSONAL,
            'owner_id' => $ownerA->id,
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $wsA->id,
            'user_id' => $ownerA->id,
            'joined_at' => now(),
        ]);

        $wsB = Workspace::query()->create([
            'name' => 'Workspace Rahasia B',
            'type' => WorkspaceType::FAMILY,
            'owner_id' => $ownerB->id,
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $wsB->id,
            'user_id' => $ownerB->id,
            'joined_at' => now(),
        ]);

        $this->loginUser($ownerA);

        $response = $this->withHeaders($this->spaHeaders())
            ->getJson('/api/workspaces');

        $response->assertOk()
            ->assertJsonCount(1, 'workspaces')
            ->assertJsonFragment(['id' => $wsA->id, 'name' => 'Workspace A'])
            ->assertJsonMissing(['id' => $wsB->id, 'name' => 'Workspace Rahasia B']);
    }

    public function test_non_member_cannot_view_update_or_delete_another_users_workspace(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $workspace = Workspace::query()->create([
            'name' => 'Private Owner Workspace',
            'type' => WorkspaceType::PERSONAL,
            'owner_id' => $owner->id,
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $owner->id,
            'joined_at' => now(),
        ]);

        $this->loginUser($otherUser);

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspace->id}")
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->patchJson("/api/workspaces/{$workspace->id}", ['name' => 'Dibajak'])
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$workspace->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('workspaces', [
            'id' => $workspace->id,
            'name' => 'Private Owner Workspace',
        ]);
    }

    public function test_non_owner_member_can_view_but_cannot_update_or_delete_workspace(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();

        $workspace = Workspace::query()->create([
            'name' => 'Shared Family',
            'type' => WorkspaceType::FAMILY,
            'owner_id' => $owner->id,
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $owner->id,
            'joined_at' => now(),
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $member->id,
            'joined_at' => now(),
        ]);

        $this->loginUser($member);

        $this->withHeaders($this->spaHeaders())
            ->getJson("/api/workspaces/{$workspace->id}")
            ->assertOk()
            ->assertJson([
                'workspace' => [
                    'id' => $workspace->id,
                    'is_owner' => false,
                ],
            ]);

        $this->withHeaders($this->spaHeaders())
            ->patchJson("/api/workspaces/{$workspace->id}", ['name' => 'Ubah Nama'])
            ->assertForbidden();

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$workspace->id}")
            ->assertForbidden();
    }

    public function test_owner_can_update_and_delete_workspace(): void
    {
        $owner = User::factory()->create();
        $this->loginUser($owner);

        $createResponse = $this->withHeaders($this->spaHeaders())
            ->postJson('/api/workspaces', [
                'name' => 'Workspace Awal',
                'type' => 'PERSONAL',
            ])
            ->assertCreated();

        $workspaceId = (string) $createResponse->json('workspace.id');

        $this->withHeaders($this->spaHeaders())
            ->patchJson("/api/workspaces/{$workspaceId}", [
                'name' => 'Workspace Diperbarui',
                'type' => 'SHARED',
                'description' => 'Deskripsi baru',
            ])
            ->assertOk()
            ->assertJson([
                'message' => 'Workspace berhasil diperbarui.',
                'workspace' => [
                    'id' => $workspaceId,
                    'name' => 'Workspace Diperbarui',
                    'type' => 'SHARED',
                    'description' => 'Deskripsi baru',
                ],
            ]);

        $this->withHeaders($this->spaHeaders())
            ->deleteJson("/api/workspaces/{$workspaceId}")
            ->assertOk()
            ->assertJson(['message' => 'Workspace berhasil dihapus.']);

        $this->assertDatabaseMissing('workspaces', ['id' => $workspaceId]);
        $this->assertDatabaseMissing('workspace_members', ['workspace_id' => $workspaceId]);
    }

    public function test_current_workspace_selection_persists_and_rejects_unauthorized_workspace_id(): void
    {
        $user = User::factory()->create();
        $stranger = User::factory()->create();

        $ws1 = Workspace::query()->create([
            'name' => 'Pertama',
            'type' => WorkspaceType::PERSONAL,
            'owner_id' => $user->id,
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $ws1->id,
            'user_id' => $user->id,
            'joined_at' => now(),
        ]);

        $ws2 = Workspace::query()->create([
            'name' => 'Kedua',
            'type' => WorkspaceType::FAMILY,
            'owner_id' => $user->id,
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $ws2->id,
            'user_id' => $user->id,
            'joined_at' => now(),
        ]);

        $strangerWs = Workspace::query()->create([
            'name' => 'Milik Orang Lain',
            'type' => WorkspaceType::SHARED,
            'owner_id' => $stranger->id,
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $strangerWs->id,
            'user_id' => $stranger->id,
            'joined_at' => now(),
        ]);

        $this->loginUser($user);

        // Tanpa workspace terpilih, fallback ke workspace milik user yang tersedia
        $this->withHeaders($this->spaHeaders())
            ->getJson('/api/workspaces/current')
            ->assertOk()
            ->assertJsonPath('workspace.id', $ws1->id);

        // Switch ke ws2 lewat X-Workspace-Id
        $this->withHeaders($this->spaHeaders(['X-Workspace-Id' => $ws2->id]))
            ->getJson('/api/workspaces/current')
            ->assertOk()
            ->assertJsonPath('workspace.id', $ws2->id);

        // Refresh tanpa header tetap mengingat ws2 di sesi backend
        $this->withHeaders($this->spaHeaders())
            ->getJson('/api/workspaces/current')
            ->assertOk()
            ->assertJsonPath('workspace.id', $ws2->id);

        // Percobaan memilih workspace milik user lain wajib ditolak (403)
        $this->withHeaders($this->spaHeaders(['X-Workspace-Id' => $strangerWs->id]))
            ->getJson('/api/workspaces/current')
            ->assertForbidden();
    }

    public function test_current_workspace_returns_null_when_user_has_no_workspaces(): void
    {
        $user = User::factory()->create();
        $this->loginUser($user);

        $this->withHeaders($this->spaHeaders())
            ->getJson('/api/workspaces/current')
            ->assertOk()
            ->assertJson([
                'workspace' => null,
            ]);
    }
}
