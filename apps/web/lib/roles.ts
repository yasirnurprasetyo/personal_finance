import type { WorkspaceRole } from "../types/workspace";

export interface WorkspaceRoleMeta {
  role: WorkspaceRole;
  label: string;
  shortLabel: string;
  badgeVariant: "default" | "secondary" | "outline" | "success" | "warning";
  summary: string;
  capabilities: string[];
  restrictions: string[];
}

export const WORKSPACE_ROLE_META: Record<WorkspaceRole, WorkspaceRoleMeta> = {
  OWNER: {
    role: "OWNER",
    label: "Pemilik (OWNER)",
    shortLabel: "Pemilik",
    badgeVariant: "default",
    summary: "Kontrol penuh atas seluruh pengaturan, anggota, dan kepemilikan workspace.",
    capabilities: [
      "Melihat dan memperbarui pengaturan workspace",
      "Menghapus workspace secara permanen",
      "Melihat daftar anggota dan mengelola seluruh peran (ADMIN, MEMBER, VIEWER)",
      "Menghapus anggota non-pemilik dari workspace",
      "Mentransfer kepemilikan workspace ke anggota aktif lain",
      "Mengakses seluruh modul keuangan workspace",
    ],
    restrictions: [
      "Tidak dapat meninggalkan workspace selama masih menjadi satu-satunya OWNER",
    ],
  },
  ADMIN: {
    role: "ADMIN",
    label: "Administrator (ADMIN)",
    shortLabel: "Administrator",
    badgeVariant: "warning",
    summary: "Administrasi operasional workspace serta pengelolaan terbatas untuk anggota.",
    capabilities: [
      "Melihat informasi dan memperbarui pengaturan workspace yang diizinkan",
      "Melihat daftar seluruh anggota workspace",
      "Mengubah peran antara Anggota (MEMBER) dan Pengamat (VIEWER)",
      "Menghapus anggota ber-peran Anggota (MEMBER) atau Pengamat (VIEWER)",
      "Mengakses modul keuangan yang diizinkan",
    ],
    restrictions: [
      "Tidak dapat menghapus workspace atau mentransfer kepemilikan",
      "Tidak dapat menetapkan peran OWNER atau ADMIN",
      "Tidak dapat mengubah peran atau menghapus OWNER maupun sesama ADMIN",
    ],
  },
  MEMBER: {
    role: "MEMBER",
    label: "Anggota (MEMBER)",
    shortLabel: "Anggota",
    badgeVariant: "success",
    summary: "Akses operasional pencatatan keuangan sesuai izin modul workspace.",
    capabilities: [
      "Melihat informasi dasar workspace",
      "Mengakses modul keuangan dan mencatat data keuangan yang diizinkan",
    ],
    restrictions: [
      "Tidak dapat melihat atau mengelola daftar anggota workspace",
      "Tidak dapat mengubah pengaturan, peran, atau kepemilikan workspace",
    ],
  },
  VIEWER: {
    role: "VIEWER",
    label: "Pengamat (VIEWER)",
    shortLabel: "Pengamat",
    badgeVariant: "secondary",
    summary: "Akses baca-saja terhadap informasi dan laporan workspace yang diizinkan.",
    capabilities: [
      "Melihat informasi dasar workspace",
      "Melihat informasi keuangan dalam mode baca-saja (read-only)",
    ],
    restrictions: [
      "Tidak dapat membuat, mengubah, atau menghapus catatan keuangan",
      "Tidak dapat melihat atau mengelola anggota workspace",
      "Tidak dapat mengubah pengaturan workspace",
    ],
  },
};

export const WORKSPACE_ROLES_ORDER: WorkspaceRole[] = [
  "OWNER",
  "ADMIN",
  "MEMBER",
  "VIEWER",
];

export interface RolePermissionRow {
  capability: string;
  OWNER: boolean;
  ADMIN: boolean;
  MEMBER: boolean;
  VIEWER: boolean;
}

export const ROLE_PERMISSION_MATRIX: RolePermissionRow[] = [
  {
    capability: "Melihat informasi workspace",
    OWNER: true,
    ADMIN: true,
    MEMBER: true,
    VIEWER: true,
  },
  {
    capability: "Mengubah pengaturan workspace",
    OWNER: true,
    ADMIN: true,
    MEMBER: false,
    VIEWER: false,
  },
  {
    capability: "Menghapus workspace",
    OWNER: true,
    ADMIN: false,
    MEMBER: false,
    VIEWER: false,
  },
  {
    capability: "Melihat daftar anggota workspace",
    OWNER: true,
    ADMIN: true,
    MEMBER: false,
    VIEWER: false,
  },
  {
    capability: "Mengubah peran MEMBER dan VIEWER",
    OWNER: true,
    ADMIN: true,
    MEMBER: false,
    VIEWER: false,
  },
  {
    capability: "Mengubah peran ke/dari ADMIN",
    OWNER: true,
    ADMIN: false,
    MEMBER: false,
    VIEWER: false,
  },
  {
    capability: "Menghapus anggota MEMBER dan VIEWER",
    OWNER: true,
    ADMIN: true,
    MEMBER: false,
    VIEWER: false,
  },
  {
    capability: "Menghapus anggota ADMIN",
    OWNER: true,
    ADMIN: false,
    MEMBER: false,
    VIEWER: false,
  },
  {
    capability: "Transfer kepemilikan workspace",
    OWNER: true,
    ADMIN: false,
    MEMBER: false,
    VIEWER: false,
  },
  {
    capability: "Mengelola Master Data (COA, Kategori, Kas & Bank, dll.)",
    OWNER: true,
    ADMIN: true,
    MEMBER: false,
    VIEWER: false,
  },
  {
    capability: "Melihat Master Data (mode baca-saja)",
    OWNER: true,
    ADMIN: true,
    MEMBER: true,
    VIEWER: true,
  },
  {
    capability: "Mencatat & mengelola data keuangan (modul mendatang)",
    OWNER: true,
    ADMIN: true,
    MEMBER: true,
    VIEWER: false,
  },
  {
    capability: "Membaca data keuangan (read-only)",
    OWNER: true,
    ADMIN: true,
    MEMBER: true,
    VIEWER: true,
  },
];

export function getWorkspaceRoleLabel(role: WorkspaceRole): string {
  return WORKSPACE_ROLE_META[role]?.label ?? role;
}

export function canActorViewMembers(role: WorkspaceRole | null | undefined): boolean {
  return role === "OWNER" || role === "ADMIN";
}

export function canActorManageMasterData(
  role: WorkspaceRole | null | undefined,
): boolean {
  return role === "OWNER" || role === "ADMIN";
}

export function canActorManageTransactions(
  role: WorkspaceRole | null | undefined,
): boolean {
  return role === "OWNER" || role === "ADMIN" || role === "MEMBER";
}

export function getAllowedTargetRolesForActor(
  actorRole: WorkspaceRole | null | undefined,
  targetRole: WorkspaceRole,
  isSelf: boolean,
): WorkspaceRole[] {
  if (isSelf || targetRole === "OWNER" || !actorRole) {
    return [];
  }

  if (actorRole === "OWNER") {
    return (["ADMIN", "MEMBER", "VIEWER"] as WorkspaceRole[]).filter(
      (role) => role !== targetRole,
    );
  }

  if (actorRole === "ADMIN") {
    if (targetRole !== "MEMBER" && targetRole !== "VIEWER") {
      return [];
    }
    return (["MEMBER", "VIEWER"] as WorkspaceRole[]).filter(
      (role) => role !== targetRole,
    );
  }

  return [];
}

export function canActorRemoveMember(
  actorRole: WorkspaceRole | null | undefined,
  targetRole: WorkspaceRole,
  isSelf: boolean,
): boolean {
  if (isSelf || targetRole === "OWNER" || !actorRole) {
    return false;
  }

  if (actorRole === "OWNER") {
    return true;
  }

  if (actorRole === "ADMIN") {
    return targetRole === "MEMBER" || targetRole === "VIEWER";
  }

  return false;
}
