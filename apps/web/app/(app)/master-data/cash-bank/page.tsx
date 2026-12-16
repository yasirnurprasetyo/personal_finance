"use client";

import * as React from "react";
import {
  Eye,
  Info,
  MoreHorizontal,
  Pencil,
  Plus,
  RefreshCw,
  Trash2,
} from "lucide-react";
import {
  CashBankDetailDialog,
  CashBankFormDialog,
} from "@/components/master-data/cash-bank-dialogs";
import { ConfirmDeleteDialog } from "@/components/master-data/confirm-delete-dialog";
import { MasterDataFilters } from "@/components/master-data/master-data-filters";
import { MasterDataPageShell } from "@/components/master-data/master-data-page-shell";
import { MasterDataTable } from "@/components/master-data/master-data-table";
import { StatusBadge } from "@/components/master-data/status-badge";
import { useWorkspace } from "@/components/providers/workspace-provider";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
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
  deleteCashBankAccountRequest,
  listAccountsRequest,
  listCashBankAccountsRequest,
} from "@/lib/api-client";
import {
  CASH_BANK_TYPE_LABELS,
  CASH_BANK_TYPE_OPTIONS,
} from "@/lib/master-data";
import { canActorManageMasterData } from "@/lib/roles";
import type { CashBankAccount, CashBankAccountType } from "@/types/master-data";

const PAGE_SIZE = 15;

export default function CashBankPage() {
  const { currentWorkspace, workspaceVersion } = useWorkspace();
  const actorRole = currentWorkspace?.current_user_role ?? null;
  const canManage = canActorManageMasterData(actorRole);

  const [search, setSearch] = React.useState("");
  const [accountTypeFilter, setAccountTypeFilter] = React.useState<
    "ALL" | CashBankAccountType
  >("ALL");
  const [statusFilter, setStatusFilter] = React.useState<
    "ALL" | "ACTIVE" | "INACTIVE"
  >("ALL");
  const [page, setPage] = React.useState(1);

  const [formOpen, setFormOpen] = React.useState(false);
  const [formMode, setFormMode] = React.useState<"create" | "edit">("create");
  const [selectedItem, setSelectedItem] =
    React.useState<CashBankAccount | null>(null);
  const [detailId, setDetailId] = React.useState<string | null>(null);
  const [deleteTarget, setDeleteTarget] =
    React.useState<CashBankAccount | null>(null);

  React.useEffect(() => {
    setSearch("");
    setAccountTypeFilter("ALL");
    setStatusFilter("ALL");
    setPage(1);
    setFormOpen(false);
    setSelectedItem(null);
    setDetailId(null);
    setDeleteTarget(null);
  }, [currentWorkspace?.id, workspaceVersion]);

  const isActiveParam =
    statusFilter === "ALL" ? null : statusFilter === "ACTIVE";

  const fetchList = React.useCallback(
    (workspaceId: string, signal: AbortSignal) =>
      listCashBankAccountsRequest(
        workspaceId,
        {
          search: search.trim() || undefined,
          account_type:
            accountTypeFilter === "ALL" ? undefined : accountTypeFilter,
          is_active: isActiveParam,
          page,
          per_page: PAGE_SIZE,
        },
        signal,
      ),
    [search, accountTypeFilter, isActiveParam, page],
  );

  const { data, isLoading, error, refetch } = useWorkspaceQuery({
    fetcher: fetchList,
    defaultErrorMessage: "Gagal memuat daftar akun Kas & Bank.",
  });

  const fetchAssetCoa = React.useCallback(
    (workspaceId: string, signal: AbortSignal) =>
      listAccountsRequest(
        workspaceId,
        { account_type: "ASSET", per_page: 100 },
        signal,
      ),
    [],
  );

  const { data: assetCoaData, refetch: refetchAssetCoa } = useWorkspaceQuery({
    fetcher: fetchAssetCoa,
    enabled: canManage,
    defaultErrorMessage: "Gagal memuat daftar akun COA Aset.",
  });

  const refreshAll = React.useCallback(async () => {
    await Promise.all([
      refetch(),
      canManage ? refetchAssetCoa() : Promise.resolve(),
    ]);
  }, [refetch, refetchAssetCoa, canManage]);

  const accounts = data?.cash_bank_accounts ?? [];

  return (
    <MasterDataPageShell
      title="Kas & Bank"
      description="Kelola akun kas tunai, rekening bank, dan dompet digital yang terhubung ke akun COA bertipe Aset."
      breadcrumbLabel="Kas & Bank"
      actions={
        <div className="flex flex-wrap items-center gap-2">
          <Button
            type="button"
            variant="outline"
            size="icon"
            aria-label="Muat ulang daftar Kas & Bank"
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
                setSelectedItem(null);
                setFormOpen(true);
              }}
            >
              <Plus className="h-4 w-4" />
              <span>Tambah Kas & Bank</span>
            </Button>
          ) : null}
        </div>
      }
    >
      <Alert>
        <Info className="h-4 w-4" />
        <AlertTitle>Saldo Diturunkan dari Jurnal Akuntansi</AlertTitle>
        <AlertDescription>
          Halaman ini mengelola data master akun Kas & Bank. Saldo masing-masing
          akun akan dihitung secara otomatis dari catatan jurnal pada phase
          transaksi dan pelaporan mendatang.
        </AlertDescription>
      </Alert>

      <MasterDataTable
        searchValue={search}
        onSearchChange={(value) => {
          setSearch(value);
          setPage(1);
        }}
        searchPlaceholder="Cari nama akun atau institusi..."
        filterArea={
          <MasterDataFilters
            typeValue={accountTypeFilter}
            onTypeChange={(value) => {
              setAccountTypeFilter(value as "ALL" | CashBankAccountType);
              setPage(1);
            }}
            typeOptions={CASH_BANK_TYPE_OPTIONS}
            typePlaceholder="Semua Jenis Akun"
            typeAriaLabel="Filter berdasarkan jenis akun Kas & Bank"
            statusValue={statusFilter}
            onStatusChange={(value) => {
              setStatusFilter(value);
              setPage(1);
            }}
          />
        }
        isLoading={isLoading}
        loadingColumnCount={7}
        loadingRowCount={5}
        isError={Boolean(error)}
        errorMessage={error ?? undefined}
        onRetry={() => void refreshAll()}
        isEmpty={!isLoading && !error && accounts.length === 0}
        emptyTitle="Belum ada akun Kas & Bank"
        emptyDescription={
          search || accountTypeFilter !== "ALL" || statusFilter !== "ALL"
            ? "Tidak ada akun Kas & Bank yang sesuai dengan pencarian atau filter."
            : "Tambahkan akun kas tunai, rekening bank, atau e-wallet dan tautkan ke COA Aset."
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
                setSelectedItem(null);
                setFormOpen(true);
              }}
            >
              <Plus className="h-4 w-4" />
              <span>Tambah Kas & Bank Pertama</span>
            </Button>
          ) : undefined
        }
        pagination={
          data?.meta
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
              <TableHead>Nama Akun</TableHead>
              <TableHead>Jenis Akun</TableHead>
              <TableHead>Nama Institusi</TableHead>
              <TableHead>Nomor Rekening</TableHead>
              <TableHead>COA Terkait</TableHead>
              <TableHead>Status</TableHead>
              <TableHead className="text-right">Aksi</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {accounts.map((item) => (
              <TableRow key={item.id}>
                <TableCell className="font-medium text-foreground">
                  {item.name}
                </TableCell>
                <TableCell>
                  <Badge variant="outline">
                    {CASH_BANK_TYPE_LABELS[item.account_type]}
                  </Badge>
                </TableCell>
                <TableCell className="text-muted-foreground">
                  {item.institution_name ?? "-"}
                </TableCell>
                <TableCell className="font-mono text-xs text-muted-foreground">
                  {item.account_number ?? "-"}
                </TableCell>
                <TableCell className="text-muted-foreground">
                  {item.linked_coa
                    ? `${item.linked_coa.code} — ${item.linked_coa.name}`
                    : "-"}
                </TableCell>
                <TableCell>
                  <StatusBadge isActive={item.is_active} />
                </TableCell>
                <TableCell className="text-right">
                  <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                      <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label={`Aksi untuk ${item.name}`}
                      >
                        <MoreHorizontal className="h-4 w-4" />
                      </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                      <DropdownMenuLabel>Aksi Kas & Bank</DropdownMenuLabel>
                      <DropdownMenuSeparator />
                      <DropdownMenuItem onClick={() => setDetailId(item.id)}>
                        <Eye className="h-4 w-4" />
                        <span>Lihat Detail</span>
                      </DropdownMenuItem>
                      {canManage ? (
                        <>
                          <DropdownMenuItem
                            onClick={() => {
                              setFormMode("edit");
                              setSelectedItem(item);
                              setFormOpen(true);
                            }}
                          >
                            <Pencil className="h-4 w-4" />
                            <span>Ubah</span>
                          </DropdownMenuItem>
                          <DropdownMenuSeparator />
                          <DropdownMenuItem
                            onClick={() => setDeleteTarget(item)}
                            className="text-destructive focus:text-destructive"
                          >
                            <Trash2 className="h-4 w-4" />
                            <span>Hapus</span>
                          </DropdownMenuItem>
                        </>
                      ) : null}
                    </DropdownMenuContent>
                  </DropdownMenu>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </MasterDataTable>

      {currentWorkspace ? (
        <>
          <CashBankFormDialog
            open={formOpen}
            onOpenChange={setFormOpen}
            workspaceId={currentWorkspace.id}
            mode={formMode}
            cashBank={selectedItem}
            assetCoaAccounts={assetCoaData?.accounts ?? []}
            onSuccess={refreshAll}
          />

          <CashBankDetailDialog
            open={Boolean(detailId)}
            onOpenChange={(open) => {
              if (!open) {
                setDetailId(null);
              }
            }}
            workspaceId={currentWorkspace.id}
            cashBankId={detailId}
          />

          <ConfirmDeleteDialog
            open={Boolean(deleteTarget)}
            onOpenChange={(open) => {
              if (!open) {
                setDeleteTarget(null);
              }
            }}
            title="Hapus Akun Kas & Bank"
            description={
              deleteTarget
                ? `Apakah Anda yakin ingin menghapus akun Kas & Bank "${deleteTarget.name}"?`
                : ""
            }
            warningText="Penghapusan akun Kas & Bank tidak akan menghapus akun COA tertaut. Jika sudah dipakai transaksi, nonaktifkan status akun sebagai gantinya."
            onConfirm={async () => {
              if (!deleteTarget) {
                return;
              }
              const res = await deleteCashBankAccountRequest(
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
