<?php

namespace App\Enums;

enum WorkspaceRole: string
{
    case OWNER = 'OWNER';
    case ADMIN = 'ADMIN';
    case MEMBER = 'MEMBER';
    case VIEWER = 'VIEWER';

    public function label(): string
    {
        return match ($this) {
            self::OWNER => 'Owner',
            self::ADMIN => 'Admin',
            self::MEMBER => 'Member',
            self::VIEWER => 'Viewer',
        };
    }

    public function canUpdateWorkspace(): bool
    {
        return match ($this) {
            self::OWNER, self::ADMIN => true,
            self::MEMBER, self::VIEWER => false,
        };
    }

    public function canDeleteWorkspace(): bool
    {
        return $this === self::OWNER;
    }

    public function canViewMembers(): bool
    {
        return match ($this) {
            self::OWNER, self::ADMIN => true,
            self::MEMBER, self::VIEWER => false,
        };
    }

    public function canManageMembers(): bool
    {
        return match ($this) {
            self::OWNER, self::ADMIN => true,
            self::MEMBER, self::VIEWER => false,
        };
    }

    public function canTransferOwnership(): bool
    {
        return $this === self::OWNER;
    }

    public function canManageFinancialRecords(): bool
    {
        return match ($this) {
            self::OWNER, self::ADMIN, self::MEMBER => true,
            self::VIEWER => false,
        };
    }

    public function canReadFinancialRecords(): bool
    {
        return true;
    }

    public function canManageMasterData(): bool
    {
        return match ($this) {
            self::OWNER, self::ADMIN => true,
            self::MEMBER, self::VIEWER => false,
        };
    }

    public function canReadMasterData(): bool
    {
        return true;
    }

    /**
     * Validasi apakah peran aktor berhak mengubah peran anggota target menjadi $newRole.
     */
    public function canAssignRole(self $targetCurrentRole, self $newRole, bool $isSelf): bool
    {
        // Perubahan menjadi OWNER hanya boleh melalui proses transfer ownership eksplisit.
        if ($newRole === self::OWNER) {
            return false;
        }

        // Role OWNER tidak dapat diturunkan lewat perubahan role biasa.
        if ($targetCurrentRole === self::OWNER) {
            return false;
        }

        // Tidak ada peran yang boleh mengubah atau menaikkan perannya sendiri.
        if ($isSelf) {
            return false;
        }

        return match ($this) {
            self::OWNER => in_array($newRole, [self::ADMIN, self::MEMBER, self::VIEWER], true),
            self::ADMIN => in_array($targetCurrentRole, [self::MEMBER, self::VIEWER], true)
                && in_array($newRole, [self::MEMBER, self::VIEWER], true),
            self::MEMBER, self::VIEWER => false,
        };
    }

    /**
     * Validasi apakah peran aktor berhak menghapus anggota target dari workspace.
     */
    public function canRemoveMember(self $targetCurrentRole, bool $isSelf): bool
    {
        // OWNER terakhir tidak pernah boleh dihapus atau keluar langsung.
        if ($targetCurrentRole === self::OWNER) {
            return false;
        }

        if ($isSelf) {
            return false;
        }

        return match ($this) {
            self::OWNER => true,
            self::ADMIN => in_array($targetCurrentRole, [self::MEMBER, self::VIEWER], true),
            self::MEMBER, self::VIEWER => false,
        };
    }
}
