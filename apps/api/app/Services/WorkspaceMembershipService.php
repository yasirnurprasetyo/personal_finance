<?php

namespace App\Services;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class WorkspaceMembershipService
{
    public function changeMemberRole(
        Workspace $workspace,
        WorkspaceMember $member,
        WorkspaceRole $newRole,
        User $actor,
    ): WorkspaceMember {
        Gate::authorize('manageMembers', $workspace);

        if ($member->workspace_id !== $workspace->id) {
            abort(404, 'Anggota tidak ditemukan pada workspace ini.');
        }

        $member->setRelation('workspace', $workspace);
        Gate::authorize('updateRole', [$member, $newRole]);

        return DB::transaction(function () use ($workspace, $member, $newRole, $actor): WorkspaceMember {
            /** @var WorkspaceMember $lockedMember */
            $lockedMember = WorkspaceMember::query()
                ->where('id', $member->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedMember->setRelation('workspace', $workspace);
            Gate::authorize('updateRole', [$lockedMember, $newRole]);

            $oldRole = $lockedMember->role;
            $lockedMember->role = $newRole;
            $lockedMember->save();

            Log::info('workspace.member_role_changed', [
                'workspace_id' => $workspace->id,
                'member_id' => $lockedMember->id,
                'target_user_id' => $lockedMember->user_id,
                'actor_user_id' => $actor->id,
                'old_role' => $oldRole->value,
                'new_role' => $newRole->value,
                'occurred_at' => now()->toIso8601String(),
            ]);

            return $lockedMember->load('user');
        });
    }

    public function removeMember(
        Workspace $workspace,
        WorkspaceMember $member,
        User $actor,
    ): void {
        Gate::authorize('manageMembers', $workspace);

        if ($member->workspace_id !== $workspace->id) {
            abort(404, 'Anggota tidak ditemukan pada workspace ini.');
        }

        $member->setRelation('workspace', $workspace);
        Gate::authorize('remove', $member);

        DB::transaction(function () use ($workspace, $member, $actor): void {
            /** @var WorkspaceMember $lockedMember */
            $lockedMember = WorkspaceMember::query()
                ->where('id', $member->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedMember->setRelation('workspace', $workspace);
            Gate::authorize('remove', $lockedMember);

            if ($lockedMember->role === WorkspaceRole::OWNER) {
                throw new RuntimeException('Pemilik workspace tidak dapat dihapus.');
            }

            $removedUserId = $lockedMember->user_id;
            $removedRole = $lockedMember->role->value;
            $lockedMember->delete();

            Log::info('workspace.member_removed', [
                'workspace_id' => $workspace->id,
                'member_id' => $lockedMember->id,
                'removed_user_id' => $removedUserId,
                'removed_role' => $removedRole,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);
        });
    }

    public function transferOwnership(
        Workspace $workspace,
        string $targetUserId,
        User $actor,
    ): Workspace {
        Gate::authorize('transferOwnership', $workspace);

        if ($targetUserId === $actor->id) {
            throw ValidationException::withMessages([
                'target_user_id' => ['Tidak dapat mentransfer kepemilikan ke diri sendiri.'],
            ]);
        }

        return DB::transaction(function () use ($workspace, $targetUserId, $actor): Workspace {
            /** @var Workspace $lockedWorkspace */
            $lockedWorkspace = Workspace::query()
                ->where('id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            Gate::authorize('transferOwnership', $lockedWorkspace);

            /** @var WorkspaceMember|null $currentOwnerMember */
            $currentOwnerMember = WorkspaceMember::query()
                ->where('workspace_id', $lockedWorkspace->id)
                ->where('user_id', $actor->id)
                ->lockForUpdate()
                ->first();

            /** @var WorkspaceMember|null $targetMember */
            $targetMember = WorkspaceMember::query()
                ->where('workspace_id', $lockedWorkspace->id)
                ->where('user_id', $targetUserId)
                ->lockForUpdate()
                ->first();

            if ($targetMember === null) {
                throw ValidationException::withMessages([
                    'target_user_id' => ['Pengguna tujuan harus sudah menjadi anggota aktif workspace ini.'],
                ]);
            }

            if ($currentOwnerMember === null || $currentOwnerMember->role !== WorkspaceRole::OWNER) {
                abort(403, 'Anda bukan pemilik aktif workspace ini.');
            }

            // Turunkan owner lama menjadi ADMIN terlebih dahulu agar unique index owner tunggal tetap terjaga.
            $currentOwnerMember->role = WorkspaceRole::ADMIN;
            $currentOwnerMember->save();

            $targetMember->role = WorkspaceRole::OWNER;
            $targetMember->save();

            $lockedWorkspace->owner_id = $targetMember->user_id;
            $lockedWorkspace->save();

            $ownerCount = WorkspaceMember::query()
                ->where('workspace_id', $lockedWorkspace->id)
                ->where('role', WorkspaceRole::OWNER)
                ->count();

            if ($ownerCount !== 1) {
                throw new RuntimeException('Integritas kepemilikan workspace tidak valid.');
            }

            Log::info('workspace.ownership_transferred', [
                'workspace_id' => $lockedWorkspace->id,
                'previous_owner_id' => $actor->id,
                'new_owner_id' => $targetMember->user_id,
                'previous_owner_new_role' => WorkspaceRole::ADMIN->value,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);

            return $lockedWorkspace->load('owner');
        });
    }
}
