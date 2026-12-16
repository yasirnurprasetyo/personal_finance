"use client";

import * as React from "react";
import {
  CornerDownRight,
  Eye,
  GitFork,
  List,
  Lock,
  MoreHorizontal,
  Pencil,
  Plus,
  Power,
  RefreshCw,
  Trash2,
} from "lucide-react";
import { toast } from "sonner";
import {
  AccountDetailDialog,
  AccountFormDialog,
} from "@/components/master-data/account-dialogs";
import { ConfirmDeleteDialog } from "@/components/master-data/confirm-delete-dialog";
import { MasterDataFilters } from "@/components/master-data/master-data-filters";
import { MasterDataPageShell } from "@/components/master-data/master-data-page-shell";
import { MasterDataTable } from "@/components/master-data/master-data-table";
import { StatusBadge } from "@/components/master-data/status-badge";
import { useAuth } from "@/components/providers/auth-provider";
import { useWorkspace } from "@/components/providers/workspace-provider";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { useWorkspaceQuery } from "@/hooks/use-workspace-resource";
import {
  ApiError,
  deleteAccountRequest,
  listAccountsRequest,
  updateAccountRequest,
} from "@/lib/api-client";
import {
  ACCOUNT_TYPE_LABELS,
  ACCOUNT_TYPE_OPTIONS,
  NORMAL_BALANCE_LABELS,
} from "@/lib/master-data";
import { canActorManageMasterData } from "@/lib/roles";
import { cn } from "@/lib/utils";
import type { Account, AccountType } from "@/types/master-data";

const PAGE_SIZE = 15;

interface FlattenedAccountRow {
  account: Account;
  depth: number;
}

function flattenAccountTree(
  nodes: Account[],
  depth = 0,
): FlattenedAccountRow[] {
  const rows: FlattenedAccountRow[] = [];
  for (const node of nodes) {
    rows.push({ account: node, depth });
    if (node.children && node.children.length > 0) {
      rows.push(...flattenAccountTree(node.children, depth + 1));
    }
  }
  return rows;
}

export default function AccountsPage() {
  const { refreshUser } = useAuth();
  const { currentWorkspace, workspaceVersion } = useWorkspace();

  const actorRole = currentWorkspace?.current_user_role ?? null;
  const canManage = canActorManageMasterData(actorRole);

  const [search, setSearch] = React.useState("");
  const [accountTypeFilter, setAccountTypeFilter] = React.useState<
    "ALL" | AccountType
  >("ALL");
  const [statusFilter, setStatusFilter] = React.useState<
    "ALL" | "ACTIVE" | "INACTIVE"
  >("ALL");
  const [viewMode, setViewMode] = React.useState<"list" | "tree">("list");
  const [page, setPage] = React.useState(1);

  const [formOpen, setFormOpen] = React.useState(false);
  const [formMode, setFormMode] = React.useState<"create" | "edit">("create");
  const [selectedAccount, setSelectedAccount] = React.useState<Account | null>(
    null,
  );
  const [detailAccountId, setDetailAccountId] = React.useState<string | null>(
    null,
  );
  const [deleteTarget, setDeleteTarget] = React.useState<Account | null>(null);

  React.useEffect(() => {
    setSearch("");
    setAccountTypeFilter("ALL");
    setStatusFilter("ALL");
    setPage(1);
    setFormOpen(false);
    setSelectedAccount(null);
    setDetailAccountId(null);
    setDeleteTarget(null);
  }, [currentWorkspace?.id, workspaceVersion]);

  const isActiveParam =
    statusFilter === "ALL" ? null : statusFilter === "ACTIVE";

  const fetchList = React.useCallback(
    (workspaceId: string, signal: AbortSignal) =>
      listAccountsRequest(
        workspaceId,
        {
          search: search.trim() || undefined,
          account_type:
            accountTypeFilter === "ALL" ? undefined : accountTypeFilter,
          is_active: isActiveParam,
          tree: viewMode === "tree" ? true : undefined,
          page: viewMode === "list" ? page : undefined,
          per_page: viewMode === "list" ? PAGE_SIZE : undefined,
        },
        signal,
      ),
    [search, accountTypeFilter, isActiveParam, viewMode, page],
  );

  const { data, isLoading, error, refetch } = useWorkspaceQuery({
    fetcher: fetchList,
    defaultErrorMessage: "Gagal memuat daftar akun COA.",
  });

  const fetchParentCandidates = React.useCallback(
    (workspaceId: string, signal: AbortSignal) =>
      listAccountsRequest(workspaceId, { per_page: 100 }, signal),
    [],
  );

  const { data: parentPoolData, refetch: refetchParentPool } =
    useWorkspaceQuery({
      fetcher: fetchParentCandidates,
      enabled: canManage,
      defaultErrorMessage: "Gagal memuat daftar akun induk.",
    });

  const refreshAll = React.useCallback(async () => {
    await Promise.all([
      refetch(),
      canManage ? refetchParentPool() : Promise.resolve(),
    ]);
  }, [refetch, refetchParentPool, canManage]);

  const rows: FlattenedAccountRow[] = React.useMemo(() => {
    const accounts = data?.accounts ?? [];
    if (viewMode === "tree") {
      return flattenAccountTree(accounts);
    }
    return accounts.map((account) => ({ account, depth: 0 }));
  }, [data?.accounts, viewMode]);

  const parentCandidates = parentPoolData?.accounts ?? data?.accounts ?? [];

  const handleToggleActive = async (account: Account) => {
    if (!currentWorkspace) {
      return;
    }

    try {
      const response = await updateAccountRequest(
        currentWorkspace.id,
        account.id,
        { is_active: !account.is_active },
      );
      toast.success(
        response.message ??
          (account.is_active
            ? "Akun berhasil dinonaktifkan."
            : "Akun berhasil diaktifkan."),
      );
      await refreshAll();
    } catch (err) {
      if (err instanceof ApiError) {
        if (err.status === 401) {
          await refreshUser();
        }
        toast.error(err.message);
      } else {
        toast.error("Gagal memperbarui status akun.");
      }
    }
  };

  return (
    <MasterDataPageShell
      title="Daftar Akun"
      description="Kelola Bagan Akun (Chart of Accounts) beserta tipe akun, saldo normal, dan hierarki per workspace."
      breadcrumbLabel="Daftar Akun (COA)"
      actions={
        <div className="flex flex-wrap items-center gap-2">
          <Button
            type="button"
            variant="outline"
            size="icon"
            aria-label="Muat ulang daftar akun"
            disabled={isLoading}
            onClick={() => void refreshAll()}
          >
            <RefreshCw className="h-4 w-4" />
          </Button>
          {canManage ? (
            <Button
              type="button"
              onClick={() => {
                setFormMode("create");
                setSelectedAccount(null);
                setFormOpen(true);
              }}
            >
              <Plus className="h-4 w-4" />
              <span>Tambah Akun</span>
            </Button>
          ) : null}
        </div>
      }
    >
      <MasterDataTable
        searchValue={search}
        onSearchChange={(value) => {
          setSearch(value);
          setPage(1);
        }}
        searchPlaceholder="Cari kode atau nama akun..."
        filterArea={
          <MasterDataFilters
            typeValue={accountTypeFilter}
            onTypeChange={(value) => {
              setAccountTypeFilter(value as "ALL" | AccountType);
              setPage(1);
            }}
            typeOptions={ACCOUNT_TYPE_OPTIONS.map((item) => ({
              value: item.value,
              label: item.label,
            }))}
            typePlaceholder="Semua Tipe Akun"
            typeAriaLabel="Filter berdasarkan tipe akun"
            statusValue={statusFilter}
            onStatusChange={(value) => {
              setStatusFilter(value);
              setPage(1);
            }}
          />
        }
        toolbarActions={
          <div
            role="group"
            aria-label="Mode tampilan daftar akun"
            className="inline-flex rounded-md border border-border bg-muted/40 p-0.5"
          >
            <Button
              type="button"
              size="sm"
              variant={viewMode === "list" ? "secondary" : "ghost"}
              onClick={() => {
                setViewMode("list");
                setPage(1);
              }}
              className="h-7 px-2.5 text-xs"
            >
              <List className="h-3.5 w-3.5" />
              <span>Daftar</span>
            </Button>
            <Button
              type="button"
              size="sm"
              variant={viewMode === "tree" ? "secondary" : "ghost"}
              onClick={() => setViewMode("tree")}
              className="h-7 px-2.5 text-xs"
            >
              <GitFork className="h-3.5 w-3.5" />
              <span>Hierarki</span>
            </Button>
          </div>
        }
        isLoading={isLoading}
        loadingColumnCount={7}
        loadingRowCount={5}
        isError={Boolean(error)}
        errorMessage={error ?? undefined}
        onRetry={() => void refreshAll()}
        isEmpty={!isLoading && !error && rows.length === 0}
        emptyTitle="Belum ada akun COA"
        emptyDescription={
          search || accountTypeFilter !== "ALL" || statusFilter !== "ALL"
            ? "Tidak ada akun yang cocok dengan pencarian atau filter yang dipilih."
            : "Tambahkan akun pertama untuk mulai menyusun Bagan Akun workspace ini."
        }
        emptyAction={
          canManage &&
          !search &&
          accountTypeFilter === "ALL" &&
          statusFilter === "ALL" ? (
            <Button
              type="button"
              size="sm"
              onClick={() => {
                setFormMode("create");
                setSelectedAccount(null);
                setFormOpen(true);
              }}
            >
              <Plus className="h-4 w-4" />
              <span>Tambah Akun Pertama</span>
            </Button>
          ) : undefined
        }
        pagination={
          viewMode === "list" && data?.meta
            ? {
                page: data.meta.current_page,
                pageSize: data.meta.per_page,
                totalItems: data.meta.total,
                onPageChange: setPage,
              }
            : undefined
        }
      >
        <Table>
          <TableHeader>
            <TableRow className="hover:bg-transparent">
              <TableHead>Kode Akun</TableHead>
              <TableHead>Nama Akun</TableHead>
              <TableHead>Tipe Akun</TableHead>
              <TableHead>Saldo Normal</TableHead>
              <TableHead>Akun Induk</TableHead>
              <TableHead>Status</TableHead>
              <TableHead className="text-right">Aksi</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.map(({ account, depth }) => {
              const hasChildren = (account.children_count ?? 0) > 0;
              const canDelete = !account.is_system && !hasChildren;

              return (
                <TableRow key={account.id}>
                  <TableCell className="font-mono text-xs font-semibold text-foreground">
                    {account.code}
                  </TableCell>
                  <TableCell>
                    <div
                      className={cn(
                        "flex flex-wrap items-center gap-1.5",
                        depth > 0 && "text-muted-foreground",
                      )}
                      style={
                        viewMode === "tree" && depth > 0
                          ? { paddingLeft: `${depth * 18}px` }
                          : undefined
                      }
                    >
                      {viewMode === "tree" && depth > 0 ? (
                        <CornerDownRight className="h-3.5 w-3.5 shrink-0 text-muted-foreground" />
                      ) : null}
                      <span className="font-medium text-foreground">
                        {account.name}
                      </span>
                      {account.is_system ? (
                        <Badge variant="outline" className="gap-1 text-[10px]">
                          <Lock className="h-2.5 w-2.5" />
                          <span>Sistem</span>
                        </Badge>
                      ) : null}
                    </div>
                  </TableCell>
                  <TableCell>
                    <Badge variant="outline">
                      {ACCOUNT_TYPE_LABELS[account.account_type]}
                    </Badge>
                  </TableCell>
                  <TableCell className="text-muted-foreground">
                    {NORMAL_BALANCE_LABELS[account.normal_balance]}
                  </TableCell>
                  <TableCell className="text-muted-foreground">
                    {account.parent
                      ? `${account.parent.code} — ${account.parent.name}`
                      : "-"}
                  </TableCell>
                  <TableCell>
                    <StatusBadge isActive={account.is_active} />
                  </TableCell>
                  <TableCell className="text-right">
                    <DropdownMenu>
                      <DropdownMenuTrigger asChild>
                        <Button
                          type="button"
                          variant="ghost"
                          size="icon"
                          aria-label={`Aksi untuk ${account.name}`}
                        >
                          <MoreHorizontal className="h-4 w-4" />
                        </Button>
                      </DropdownMenuTrigger>
                      <DropdownMenuContent align="end">
                        <DropdownMenuLabel>Aksi Akun</DropdownMenuLabel>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                          onClick={() => setDetailAccountId(account.id)}
                        >
                          <Eye className="h-4 w-4" />
                          <span>Lihat Detail</span>
                        </DropdownMenuItem>
                        {canManage ? (
                          <>
                            <DropdownMenuItem
                              onClick={() => {
                                setFormMode("edit");
                                setSelectedAccount(account);
                                setFormOpen(true);
                              }}
                            >
                              <Pencil className="h-4 w-4" />
                              <span>Ubah</span>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                              onClick={() => void handleToggleActive(account)}
                            >
                              <Power className="h-4 w-4" />
                              <span>
                                {account.is_active
                                  ? "Nonaktifkan"
                                  : "Aktifkan"}
                              </span>
                            </DropdownMenuItem>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                              disabled={!canDelete}
                              onClick={() => setDeleteTarget(account)}
                              className="text-destructive focus:text-destructive"
                            >
                              <Trash2 className="h-4 w-4" />
                              <span>
                                {account.is_system
                                  ? "Akun Sistem (Terkunci)"
                                  : hasChildren
                                    ? "Memiliki Sub-Akun"
                                    : "Hapus"}
                              </span>
                            </DropdownMenuItem>
                          </>
                        ) : null}
                      </DropdownMenuContent>
                    </DropdownMenu>
                  </TableCell>
                </TableRow>
              );
            })}
          </TableBody>
        </Table>
      </MasterDataTable>

      {currentWorkspace ? (
        <>
          <AccountFormDialog
            open={formOpen}
            onOpenChange={setFormOpen}
            workspaceId={currentWorkspace.id}
            mode={formMode}
            account={selectedAccount}
            parentCandidates={parentCandidates}
            onSuccess={refreshAll}
          />

          <AccountDetailDialog
            open={Boolean(detailAccountId)}
            onOpenChange={(open) => {
              if (!open) {
                setDetailAccountId(null);
              }
            }}
            workspaceId={currentWorkspace.id}
            accountId={detailAccountId}
          />

          <ConfirmDeleteDialog
            open={Boolean(deleteTarget)}
            onOpenChange={(open) => {
              if (!open) {
                setDeleteTarget(null);
              }
            }}
            title="Hapus Akun COA"
            description={
              deleteTarget
                ? `Apakah Anda yakin ingin menghapus akun "${deleteTarget.code} — ${deleteTarget.name}"?`
                : ""
            }
            warningText="Akun yang berstatus akun sistem, memiliki sub-akun, atau terhubung ke kategori/kas-bank tidak dapat dihapus."
            onConfirm={async () => {
              if (!deleteTarget) {
                return;
              }
              const res = await deleteAccountRequest(
                currentWorkspace.id,
                deleteTarget.id,
              );
              await refreshAll();
              return res.message;
            }}
          />
        </>
      ) : null}
    </MasterDataPageShell>
  );
}
