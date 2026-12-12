"use client";

import * as React from "react";
import Link from "next/link";
import {
  Building2,
  Crown,
  FolderPlus,
  MoreHorizontal,
  RefreshCw,
  ShieldAlert,
  Trash2,
  UserCog,
} from "lucide-react";
import { PageContainer } from "@/components/layout/page-container";
import { ChangeRoleDialog } from "@/components/members/change-role-dialog";
import { RemoveMemberDialog } from "@/components/members/remove-member-dialog";
import { TransferOwnershipDialog } from "@/components/members/transfer-ownership-dialog";
import { DataTableShell } from "@/components/patterns/data-table-shell";
import { useAuth } from "@/components/providers/auth-provider";
import { useWorkspace } from "@/components/providers/workspace-provider";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { ApiError, listWorkspaceMembersRequest } from "@/lib/api-client";
import { formatDateId } from "@/lib/format";
import {
  canActorRemoveMember,
  canActorViewMembers,
  getAllowedTargetRolesForActor,
  WORKSPACE_ROLE_META,
  WORKSPACE_ROLES_ORDER,
} from "@/lib/roles";
import type { WorkspaceMember, WorkspaceRole } from "@/types/workspace";

const PAGE_SIZE = 10;

export default function MembersPage() {
  const { user } = useAuth();
  const {
    currentWorkspace,
    isLoading: isWorkspaceLoading,
    workspaceVersion,
    refreshWorkspaces,
  } = useWorkspace();

  const [members, setMembers] = React.useState<WorkspaceMember[]>([]);
  const [isMembersLoading, setIsMembersLoading] = React.useState(false);
  const [membersError, setMembersError] = React.useState<string | null>(null);

  const [searchQuery, setSearchQuery] = React.useState("");
  const [roleFilter, setRoleFilter] = React.useState<"ALL" | WorkspaceRole>(
    "ALL",
  );
  const [page, setPage] = React.useState(1);

  const [roleDialogMember, setRoleDialogMember] =
    React.useState<WorkspaceMember | null>(null);
  const [removeDialogMember, setRemoveDialogMember] =
    React.useState<WorkspaceMember | null>(null);
  const [transferDialogOpen, setTransferDialogOpen] = React.useState(false);

  const actorRole = currentWorkspace?.current_user_role ?? null;
  const canViewMembers = canActorViewMembers(actorRole);

  const fetchMembers = React.useCallback(async () => {
    if (!currentWorkspace || !canViewMembers) {
      setMembers([]);
      setMembersError(null);
      setIsMembersLoading(false);
      return;
    }

    const activeWorkspaceId = currentWorkspace.id;
    setMembers([]);
    setIsMembersLoading(true);
    setMembersError(null);

    try {
      const response = await listWorkspaceMembersRequest(activeWorkspaceId);
      setMembers(response.members);
    } catch (error) {
      const message =
        error instanceof ApiError
          ? error.message
          : "Gagal memuat daftar anggota workspace.";
      setMembersError(message);
    } finally {
      setIsMembersLoading(false);
    }
  }, [currentWorkspace, canViewMembers]);

  React.useEffect(() => {
    setSearchQuery("");
    setRoleFilter("ALL");
    setPage(1);
    setRoleDialogMember(null);
    setRemoveDialogMember(null);
    setTransferDialogOpen(false);
    void fetchMembers();
  }, [currentWorkspace?.id, workspaceVersion, fetchMembers]);

  const filteredMembers = React.useMemo(() => {
    const query = searchQuery.trim().toLowerCase();
    return members.filter((member) => {
      if (roleFilter !== "ALL" && member.role !== roleFilter) {
        return false;
      }
      if (!query) {
        return true;
      }
      const name = (member.user?.name ?? "").toLowerCase();
      const email = (member.user?.email ?? "").toLowerCase();
      return name.includes(query) || email.includes(query);
    });
  }, [members, searchQuery, roleFilter]);

  const paginatedMembers = React.useMemo(() => {
    const start = (page - 1) * PAGE_SIZE;
    return filteredMembers.slice(start, start + PAGE_SIZE);
  }, [filteredMembers, page]);

  React.useEffect(() => {
    const maxPage = Math.max(1, Math.ceil(filteredMembers.length / PAGE_SIZE));
    if (page > maxPage) {
      setPage(maxPage);
    }
  }, [filteredMembers.length, page]);

  const eligibleForOwnershipTransfer = React.useMemo(
    () =>
      members.filter((m) => m.user_id !== user?.id && m.role !== "OWNER"),
    [members, user?.id],
  );

  return (
    <PageContainer
      title="Anggota Workspace"
      description={
        currentWorkspace
          ? `Kelola anggota, peran akses, dan kepemilikan untuk workspace "${currentWorkspace.name}".`
          : "Kelola daftar anggota dan peran pada workspace keuangan aktif."
      }
      breadcrumbs={[
        { label: "Beranda", href: "/dashboard" },
        { label: "PENGATURAN" },
        { label: "Anggota Workspace" },
      ]}
      isLoading={isWorkspaceLoading}
      actions={
        currentWorkspace ? (
          <div className="flex flex-wrap items-center gap-2">
            {actorRole === "OWNER" ? (
              <Button
                type="button"
                variant="outline"
                disabled={
                  isMembersLoading || eligibleForOwnershipTransfer.length === 0
                }
                onClick={() => setTransferDialogOpen(true)}
              >
                <Crown className="h-4 w-4" />
                <span>Transfer Kepemilikan</span>
              </Button>
            ) : null}
            {canViewMembers ? (
              <Button
                type="button"
                variant="outline"
                size="icon"
                aria-label="Muat ulang daftar anggota"
                disabled={isMembersLoading}
                onClick={() => void fetchMembers()}
              >
                <RefreshCw className="h-4 w-4" />
              </Button>
            ) : null}
          </div>
        ) : undefined
      }
    >
      {!currentWorkspace ? (
        <Alert>
          <Building2 className="h-4 w-4" />
          <AlertTitle>Belum ada workspace aktif</AlertTitle>
          <AlertDescription className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <span>
              Buat atau pilih workspace keuangan terlebih dahulu untuk melihat
              anggota workspace.
            </span>
            <Button asChild size="sm">
              <Link href="/workspaces">
                <FolderPlus className="h-4 w-4" />
                <span>Kelola Workspace</span>
              </Link>
            </Button>
          </AlertDescription>
        </Alert>
      ) : (
        <div className="space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-card px-4 py-3 text-sm shadow-subtle">
            <div className="flex flex-wrap items-center gap-2">
              <span className="text-muted-foreground">Workspace Aktif:</span>
              <span className="font-semibold text-foreground">
                {currentWorkspace.name}
              </span>
              <Badge variant="outline">{currentWorkspace.type_label}</Badge>
            </div>
            {actorRole ? (
              <div className="flex items-center gap-2">
                <span className="text-xs text-muted-foreground">
                  Peran Anda:
                </span>
                <Badge variant={WORKSPACE_ROLE_META[actorRole].badgeVariant}>
                  {WORKSPACE_ROLE_META[actorRole].label}
                </Badge>
              </div>
            ) : null}
          </div>

          {!canViewMembers ? (
            <Card>
              <CardHeader>
                <div className="flex items-center gap-2">
                  <ShieldAlert className="h-5 w-5 text-warning" />
                  <CardTitle>Akses Manajemen Anggota Terbatas</CardTitle>
                </div>
                <CardDescription>
                  Peran Anda pada workspace{" "}
                  <span className="font-medium text-foreground">
                    {currentWorkspace.name}
                  </span>{" "}
                  saat ini adalah{" "}
                  <span className="font-medium text-foreground">
                    {actorRole
                      ? WORKSPACE_ROLE_META[actorRole].label
                      : "Anggota"}
                  </span>
                  .
                </CardDescription>
              </CardHeader>
              <CardContent className="space-y-3 text-sm text-muted-foreground">
                <p>
                  Hanya{" "}
                  <span className="font-medium text-foreground">
                    Pemilik (OWNER)
                  </span>{" "}
                  dan{" "}
                  <span className="font-medium text-foreground">
                    Administrator (ADMIN)
                  </span>{" "}
                  yang memiliki izin untuk melihat daftar anggota maupun
                  mengubah peran di workspace ini.
                </p>
                <Button asChild variant="outline" size="sm">
                  <Link href="/roles">Lihat Detail Hak Akses Peran</Link>
                </Button>
              </CardContent>
            </Card>
          ) : (
            <DataTableShell
              searchValue={searchQuery}
              onSearchChange={(value) => {
                setSearchQuery(value);
                setPage(1);
              }}
              searchPlaceholder="Cari nama atau email anggota..."
              filterArea={
                <Select
                  value={roleFilter}
                  onValueChange={(value) => {
                    setRoleFilter(value as "ALL" | WorkspaceRole);
                    setPage(1);
                  }}
                >
                  <SelectTrigger
                    aria-label="Filter berdasarkan peran"
                    className="h-9 w-full sm:w-[210px]"
                  >
                    <SelectValue placeholder="Semua Peran" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="ALL">Semua Peran</SelectItem>
                    {WORKSPACE_ROLES_ORDER.map((role) => (
                      <SelectItem key={role} value={role}>
                        {WORKSPACE_ROLE_META[role].label}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              }
              isLoading={isMembersLoading}
              loadingColumnCount={6}
              loadingRowCount={4}
              isError={Boolean(membersError)}
              errorMessage={membersError ?? undefined}
              onRetry={() => void fetchMembers()}
              isEmpty={
                !isMembersLoading &&
                !membersError &&
                filteredMembers.length === 0
              }
              emptyTitle={
                members.length === 0
                  ? "Belum ada anggota"
                  : "Anggota tidak ditemukan"
              }
              emptyDescription={
                members.length === 0
                  ? "Daftar anggota untuk workspace ini belum tersedia."
                  : "Tidak ada anggota yang sesuai dengan kata kunci pencarian atau filter peran."
              }
              pagination={{
                page,
                pageSize: PAGE_SIZE,
                totalItems: filteredMembers.length,
                onPageChange: setPage,
              }}
            >
              <Table>
                <TableHeader>
                  <TableRow className="hover:bg-transparent">
                    <TableHead>Nama Anggota</TableHead>
                    <TableHead>Email</TableHead>
                    <TableHead>Peran</TableHead>
                    <TableHead>Status</TableHead>
                    <TableHead>Tanggal Bergabung</TableHead>
                    <TableHead className="text-right">Aksi</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {paginatedMembers.map((member) => {
                    const isSelf = member.user_id === user?.id;
                    const roleMeta = WORKSPACE_ROLE_META[member.role];
                    const allowedTargets = getAllowedTargetRolesForActor(
                      actorRole,
                      member.role,
                      isSelf,
                    );
                    const canChangeRole = allowedTargets.length > 0;
                    const canRemove = canActorRemoveMember(
                      actorRole,
                      member.role,
                      isSelf,
                    );
                    const hasAnyAction = canChangeRole || canRemove;

                    return (
                      <TableRow key={member.id}>
                        <TableCell className="font-medium">
                          <div className="flex flex-wrap items-center gap-2">
                            <span>{member.user?.name ?? member.user_id}</span>
                            {isSelf ? (
                              <Badge variant="outline">Anda</Badge>
                            ) : null}
                          </div>
                        </TableCell>
                        <TableCell className="text-muted-foreground">
                          {member.user?.email ?? "-"}
                        </TableCell>
                        <TableCell>
                          <Badge variant={roleMeta.badgeVariant}>
                            {roleMeta.label}
                          </Badge>
                        </TableCell>
                        <TableCell>
                          <Badge variant="success">Aktif</Badge>
                        </TableCell>
                        <TableCell className="text-muted-foreground tabular-nums-finance">
                          {member.joined_at
                            ? formatDateId(member.joined_at)
                            : "-"}
                        </TableCell>
                        <TableCell className="text-right">
                          {hasAnyAction ? (
                            <DropdownMenu>
                              <DropdownMenuTrigger asChild>
                                <Button
                                  type="button"
                                  variant="ghost"
                                  size="icon"
                                  aria-label={`Aksi untuk ${member.user?.name ?? "anggota"}`}
                                >
                                  <MoreHorizontal className="h-4 w-4" />
                                </Button>
                              </DropdownMenuTrigger>
                              <DropdownMenuContent align="end">
                                <DropdownMenuLabel>
                                  Kelola Anggota
                                </DropdownMenuLabel>
                                <DropdownMenuSeparator />
                                <DropdownMenuItem
                                  disabled={!canChangeRole}
                                  onClick={() => setRoleDialogMember(member)}
                                >
                                  <UserCog className="h-4 w-4" />
                                  <span>Ubah Peran</span>
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                  disabled={!canRemove}
                                  onClick={() => setRemoveDialogMember(member)}
                                  className="text-destructive focus:text-destructive"
                                >
                                  <Trash2 className="h-4 w-4" />
                                  <span>Hapus Anggota</span>
                                </DropdownMenuItem>
                              </DropdownMenuContent>
                            </DropdownMenu>
                          ) : (
                            <span className="text-xs text-muted-foreground">
                              {member.role === "OWNER"
                                ? "Pemilik Tetap"
                                : "Terbatas"}
                            </span>
                          )}
                        </TableCell>
                      </TableRow>
                    );
                  })}
                </TableBody>
              </Table>
            </DataTableShell>
          )}
        </div>
      )}

      {currentWorkspace ? (
        <>
          <ChangeRoleDialog
            open={Boolean(roleDialogMember)}
            onOpenChange={(open) => {
              if (!open) {
                setRoleDialogMember(null);
              }
            }}
            workspaceId={currentWorkspace.id}
            actorRole={actorRole}
            member={roleDialogMember}
            isSelf={roleDialogMember?.user_id === user?.id}
            onSuccess={async () => {
              await fetchMembers();
            }}
          />

          <RemoveMemberDialog
            open={Boolean(removeDialogMember)}
            onOpenChange={(open) => {
              if (!open) {
                setRemoveDialogMember(null);
              }
            }}
            workspaceId={currentWorkspace.id}
            workspaceName={currentWorkspace.name}
            member={removeDialogMember}
            onSuccess={async () => {
              await fetchMembers();
            }}
          />

          <TransferOwnershipDialog
            open={transferDialogOpen}
            onOpenChange={setTransferDialogOpen}
            workspaceId={currentWorkspace.id}
            workspaceName={currentWorkspace.name}
            members={members}
            currentUserId={user?.id}
            onSuccess={async () => {
              await refreshWorkspaces();
              await fetchMembers();
            }}
          />
        </>
      ) : null}
    </PageContainer>
  );
}
