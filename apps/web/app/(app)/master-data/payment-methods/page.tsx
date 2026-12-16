"use client";

import * as React from "react";
import {
  Eye,
  MoreHorizontal,
  Pencil,
  Plus,
  RefreshCw,
  Trash2,
} from "lucide-react";
import { ConfirmDeleteDialog } from "@/components/master-data/confirm-delete-dialog";
import { MasterDataFilters } from "@/components/master-data/master-data-filters";
import { MasterDataPageShell } from "@/components/master-data/master-data-page-shell";
import { MasterDataTable } from "@/components/master-data/master-data-table";
import {
  PaymentMethodDetailDialog,
  PaymentMethodFormDialog,
} from "@/components/master-data/payment-method-dialogs";
import { StatusBadge } from "@/components/master-data/status-badge";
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
  deletePaymentMethodRequest,
  listPaymentMethodsRequest,
} from "@/lib/api-client";
import {
  PAYMENT_METHOD_TYPE_LABELS,
  PAYMENT_METHOD_TYPE_OPTIONS,
} from "@/lib/master-data";
import { canActorManageMasterData } from "@/lib/roles";
import type { PaymentMethod, PaymentMethodType } from "@/types/master-data";

const PAGE_SIZE = 15;

export default function PaymentMethodsPage() {
  const { currentWorkspace, workspaceVersion } = useWorkspace();
  const actorRole = currentWorkspace?.current_user_role ?? null;
  const canManage = canActorManageMasterData(actorRole);

  const [search, setSearch] = React.useState("");
  const [methodTypeFilter, setMethodTypeFilter] = React.useState<
    "ALL" | PaymentMethodType
  >("ALL");
  const [statusFilter, setStatusFilter] = React.useState<
    "ALL" | "ACTIVE" | "INACTIVE"
  >("ALL");
  const [page, setPage] = React.useState(1);

  const [formOpen, setFormOpen] = React.useState(false);
  const [formMode, setFormMode] = React.useState<"create" | "edit">("create");
  const [selectedMethod, setSelectedMethod] =
    React.useState<PaymentMethod | null>(null);
  const [detailMethodId, setDetailMethodId] = React.useState<string | null>(
    null,
  );
  const [deleteTarget, setDeleteTarget] = React.useState<PaymentMethod | null>(
    null,
  );

  React.useEffect(() => {
    setSearch("");
    setMethodTypeFilter("ALL");
    setStatusFilter("ALL");
    setPage(1);
    setFormOpen(false);
    setSelectedMethod(null);
    setDetailMethodId(null);
    setDeleteTarget(null);
  }, [currentWorkspace?.id, workspaceVersion]);

  const isActiveParam =
    statusFilter === "ALL" ? null : statusFilter === "ACTIVE";

  const fetchList = React.useCallback(
    (workspaceId: string, signal: AbortSignal) =>
      listPaymentMethodsRequest(
        workspaceId,
        {
          search: search.trim() || undefined,
          method_type:
            methodTypeFilter === "ALL" ? undefined : methodTypeFilter,
          is_active: isActiveParam,
          page,
          per_page: PAGE_SIZE,
        },
        signal,
      ),
    [search, methodTypeFilter, isActiveParam, page],
  );

  const { data, isLoading, error, refetch } = useWorkspaceQuery({
    fetcher: fetchList,
    defaultErrorMessage: "Gagal memuat daftar metode pembayaran.",
  });

  const methods = data?.payment_methods ?? [];

  return (
    <MasterDataPageShell
      title="Metode Pembayaran"
      description="Kelola klasifikasi cara pembayaran transaksi (tunai, transfer bank, kartu, atau e-wallet) tanpa menyimpan kredensial sensitif."
      breadcrumbLabel="Metode Pembayaran"
      actions={
        <div className="flex flex-wrap items-center gap-2">
          <Button
            type="button"
            variant="outline"
            size="icon"
            aria-label="Muat ulang daftar metode pembayaran"
            disabled={isLoading}
            onClick={() => void refetch()}
          >
            <RefreshCw className="h-4 w-4" />
          </Button>
          {canManage ? (
            <Button
              type="button"
              onClick={() => {
                setFormMode("create");
                setSelectedMethod(null);
                setFormOpen(true);
              }}
            >
              <Plus className="h-4 w-4" />
              <span>Tambah Metode Pembayaran</span>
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
        searchPlaceholder="Cari nama metode pembayaran..."
        filterArea={
          <MasterDataFilters
            typeValue={methodTypeFilter}
            onTypeChange={(value) => {
              setMethodTypeFilter(value as "ALL" | PaymentMethodType);
              setPage(1);
            }}
            typeOptions={PAYMENT_METHOD_TYPE_OPTIONS}
            typePlaceholder="Semua Jenis Metode"
            typeAriaLabel="Filter berdasarkan jenis metode pembayaran"
            statusValue={statusFilter}
            onStatusChange={(value) => {
              setStatusFilter(value);
              setPage(1);
            }}
          />
        }
        isLoading={isLoading}
        loadingColumnCount={5}
        loadingRowCount={5}
        isError={Boolean(error)}
        errorMessage={error ?? undefined}
        onRetry={() => void refetch()}
        isEmpty={!isLoading && !error && methods.length === 0}
        emptyTitle="Belum ada metode pembayaran"
        emptyDescription={
          search || methodTypeFilter !== "ALL" || statusFilter !== "ALL"
            ? "Tidak ada metode pembayaran yang sesuai dengan pencarian atau filter."
            : "Tambahkan metode pembayaran yang digunakan pada workspace ini."
        }
        emptyAction={
          canManage &&
          !search &&
          methodTypeFilter === "ALL" &&
          statusFilter === "ALL" ? (
            <Button
              type="button"
              size="sm"
              onClick={() => {
                setFormMode("create");
                setSelectedMethod(null);
                setFormOpen(true);
              }}
            >
              <Plus className="h-4 w-4" />
              <span>Tambah Metode Pertama</span>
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
              <TableHead>Nama Metode</TableHead>
              <TableHead>Jenis Metode</TableHead>
              <TableHead>Deskripsi</TableHead>
              <TableHead>Status</TableHead>
              <TableHead className="text-right">Aksi</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {methods.map((method) => (
              <TableRow key={method.id}>
                <TableCell className="font-medium text-foreground">
                  {method.name}
                </TableCell>
                <TableCell>
                  <Badge variant="outline">
                    {PAYMENT_METHOD_TYPE_LABELS[method.method_type]}
                  </Badge>
                </TableCell>
                <TableCell className="max-w-xs truncate text-muted-foreground">
                  {method.description ?? "-"}
                </TableCell>
                <TableCell>
                  <StatusBadge isActive={method.is_active} />
                </TableCell>
                <TableCell className="text-right">
                  <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                      <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label={`Aksi untuk ${method.name}`}
                      >
                        <MoreHorizontal className="h-4 w-4" />
                      </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                      <DropdownMenuLabel>
                        Aksi Metode Pembayaran
                      </DropdownMenuLabel>
                      <DropdownMenuSeparator />
                      <DropdownMenuItem
                        onClick={() => setDetailMethodId(method.id)}
                      >
                        <Eye className="h-4 w-4" />
                        <span>Lihat Detail</span>
                      </DropdownMenuItem>
                      {canManage ? (
                        <>
                          <DropdownMenuItem
                            onClick={() => {
                              setFormMode("edit");
                              setSelectedMethod(method);
                              setFormOpen(true);
                            }}
                          >
                            <Pencil className="h-4 w-4" />
                            <span>Ubah</span>
                          </DropdownMenuItem>
                          <DropdownMenuSeparator />
                          <DropdownMenuItem
                            onClick={() => setDeleteTarget(method)}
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
          <PaymentMethodFormDialog
            open={formOpen}
            onOpenChange={setFormOpen}
            workspaceId={currentWorkspace.id}
            mode={formMode}
            method={selectedMethod}
            onSuccess={refetch}
          />

          <PaymentMethodDetailDialog
            open={Boolean(detailMethodId)}
            onOpenChange={(open) => {
              if (!open) {
                setDetailMethodId(null);
              }
            }}
            workspaceId={currentWorkspace.id}
            methodId={detailMethodId}
          />

          <ConfirmDeleteDialog
            open={Boolean(deleteTarget)}
            onOpenChange={(open) => {
              if (!open) {
                setDeleteTarget(null);
              }
            }}
            title="Hapus Metode Pembayaran"
            description={
              deleteTarget
                ? `Apakah Anda yakin ingin menghapus metode pembayaran "${deleteTarget.name}"?`
                : ""
            }
            warningText="Jika metode pembayaran sudah digunakan pada transaksi mendatang, penghapusan akan ditolak dan Anda disarankan menonaktifkan statusnya."
            onConfirm={async () => {
              if (!deleteTarget) {
                return;
              }
              const res = await deletePaymentMethodRequest(
                currentWorkspace.id,
                deleteTarget.id,
              );
              await refetch();
              return res.message;
            }}
          />
        </>
      ) : null}
    </MasterDataPageShell>
  );
}
