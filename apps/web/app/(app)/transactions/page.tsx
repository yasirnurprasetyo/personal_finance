"use client";

import * as React from "react";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import {
  ArrowLeftRight,
  CheckCircle2,
  Eye,
  Plus,
  RotateCcw,
  Trash2,
  TrendingDown,
  TrendingUp,
} from "lucide-react";
import { ConfirmDeleteDialog } from "@/components/master-data/confirm-delete-dialog";
import {
  DataTableShell,
  SortableHeader,
  type SortDirection,
} from "@/components/patterns/data-table-shell";
import { useWorkspace } from "@/components/providers/workspace-provider";
import { PostingConfirmationDialog } from "@/components/transactions/posting-confirmation-dialog";
import { TransactionPageShell } from "@/components/transactions/transaction-page-shell";
import { TransactionStatusBadge } from "@/components/transactions/transaction-status-badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { DatePicker } from "@/components/ui/date-picker";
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
import { Tabs, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { useWorkspaceQuery } from "@/hooks/use-workspace-resource";
import {
  deleteTransactionRequest,
  generateIdempotencyKey,
  listExpenseTransactionsRequest,
  listIncomeTransactionsRequest,
  listTransferTransactionsRequest,
  postTransactionRequest,
} from "@/lib/api-client";
import {
  formatDateId,
  formatDateToYmdJakarta,
  formatIdr,
  parseYmdToDate,
} from "@/lib/format";
import { canActorManageTransactions } from "@/lib/roles";
import { TRANSACTION_TYPE_LABELS } from "@/lib/transactions";
import type {
  FinancialTransaction,
  TransactionStatus,
  TransactionType,
} from "@/types/transaction";

function isValidTransactionType(value: string | null): value is TransactionType {
  return value === "INCOME" || value === "EXPENSE" || value === "TRANSFER";
}

function TransactionsListContent() {
  const searchParams = useSearchParams();
  const initialTypeParam = searchParams.get("type");
  const initialType: TransactionType = isValidTransactionType(initialTypeParam)
    ? initialTypeParam
    : "INCOME";

  const { currentWorkspace } = useWorkspace();
  const canManage = canActorManageTransactions(
    currentWorkspace?.current_user_role,
  );

  const [activeType, setActiveType] =
    React.useState<TransactionType>(initialType);
  const [searchInput, setSearchInput] = React.useState("");
  const [debouncedSearch, setDebouncedSearch] = React.useState("");
  const [statusFilter, setStatusFilter] = React.useState<
    "ALL" | TransactionStatus
  >("ALL");
  const [dateFrom, setDateFrom] = React.useState("");
  const [dateTo, setDateTo] = React.useState("");
  const [sortDirection, setSortDirection] =
    React.useState<SortDirection>("desc");
  const [page, setPage] = React.useState(1);

  const [deleteTarget, setDeleteTarget] =
    React.useState<FinancialTransaction | null>(null);
  const [postTarget, setPostTarget] =
    React.useState<FinancialTransaction | null>(null);
  const [postIdempotencyKey, setPostIdempotencyKey] = React.useState("");

  React.useEffect(() => {
    const param = searchParams.get("type");
    if (isValidTransactionType(param)) {
      setActiveType(param);
      setPage(1);
    }
  }, [searchParams]);

  React.useEffect(() => {
    const handle = window.setTimeout(() => {
      setDebouncedSearch(searchInput.trim());
      setPage(1);
    }, 300);
    return () => window.clearTimeout(handle);
  }, [searchInput]);

  React.useEffect(() => {
    setPage(1);
  }, [currentWorkspace?.id]);

  const fetcher = React.useCallback(
    (workspaceId: string, signal: AbortSignal) => {
      const params = {
        search: debouncedSearch || undefined,
        status: statusFilter === "ALL" ? undefined : statusFilter,
        date_from: dateFrom || undefined,
        date_to: dateTo || undefined,
        sort_by: "transaction_date" as const,
        sort_direction: (sortDirection ?? "desc") as "asc" | "desc",
        page,
        per_page: 15,
      };

      if (activeType === "INCOME") {
        return listIncomeTransactionsRequest(workspaceId, params, signal);
      }
      if (activeType === "EXPENSE") {
        return listExpenseTransactionsRequest(workspaceId, params, signal);
      }
      return listTransferTransactionsRequest(workspaceId, params, signal);
    },
    [activeType, debouncedSearch, statusFilter, dateFrom, dateTo, sortDirection, page],
  );

  const { data, isLoading, error, refetch } = useWorkspaceQuery({
    enabled: Boolean(currentWorkspace?.id),
    defaultErrorMessage: "Gagal memuat daftar transaksi.",
    fetcher,
  });

  const transactions = data?.transactions ?? [];
  const meta = data?.meta;

  const hasActiveFilters = Boolean(
    searchInput || statusFilter !== "ALL" || dateFrom || dateTo,
  );

  const handleResetFilters = () => {
    setSearchInput("");
    setDebouncedSearch("");
    setStatusFilter("ALL");
    setDateFrom("");
    setDateTo("");
    setPage(1);
  };

  const toggleDateSort = () => {
    setSortDirection((prev) => (prev === "desc" ? "asc" : "desc"));
    setPage(1);
  };

  const openPostConfirmation = (trx: FinancialTransaction) => {
    setPostIdempotencyKey(generateIdempotencyKey());
    setPostTarget(trx);
  };

  const createHref =
    activeType === "INCOME"
      ? "/transactions/income"
      : activeType === "EXPENSE"
        ? "/transactions/expense"
        : "/transactions/transfer";

  return (
    <TransactionPageShell
      title="Daftar Transaksi"
      description="Pantau seluruh transaksi pemasukan, pengeluaran, dan transfer beserta status posting jurnalnya."
      breadcrumbLabel="Daftar Transaksi"
      parentBreadcrumb={{ label: "Daftar Transaksi", href: "/transactions" }}
      actions={
        canManage ? (
          <div className="flex flex-wrap items-center gap-2">
            <Button size="sm" asChild>
              <Link href="/transactions/income">
                <TrendingUp className="h-4 w-4" />
                <span>Pemasukan</span>
              </Link>
            </Button>
            <Button size="sm" variant="outline" asChild>
              <Link href="/transactions/expense">
                <TrendingDown className="h-4 w-4" />
                <span>Pengeluaran</span>
              </Link>
            </Button>
            <Button size="sm" variant="outline" asChild>
              <Link href="/transactions/transfer">
                <ArrowLeftRight className="h-4 w-4" />
                <span>Transfer</span>
              </Link>
            </Button>
          </div>
        ) : undefined
      }
    >
      {currentWorkspace ? (
        <div className="space-y-4">
          <Tabs
            value={activeType}
            onValueChange={(value) => {
              if (isValidTransactionType(value)) {
                setActiveType(value);
                setPage(1);
              }
            }}
          >
            <TabsList className="grid w-full max-w-md grid-cols-3">
              <TabsTrigger value="INCOME">Pemasukan</TabsTrigger>
              <TabsTrigger value="EXPENSE">Pengeluaran</TabsTrigger>
              <TabsTrigger value="TRANSFER">Transfer</TabsTrigger>
            </TabsList>
          </Tabs>

          <Card>
            <CardContent className="pt-6">
              <DataTableShell
                searchValue={searchInput}
                onSearchChange={(val) => setSearchInput(val)}
                searchPlaceholder="Cari keterangan atau nomor referensi..."
                isLoading={isLoading}
                loadingRowCount={5}
                loadingColumnCount={7}
                isError={Boolean(error)}
                errorMessage={error ?? undefined}
                onRetry={() => void refetch()}
                isEmpty={!isLoading && !error && transactions.length === 0}
                emptyTitle={`Belum ada transaksi ${TRANSACTION_TYPE_LABELS[activeType].toLowerCase()}`}
                emptyDescription={
                  hasActiveFilters
                    ? "Tidak ada transaksi yang cocok dengan filter pencarian Anda."
                    : `Mulai catat transaksi ${TRANSACTION_TYPE_LABELS[activeType].toLowerCase()} pertama pada workspace ini.`
                }
                emptyAction={
                  hasActiveFilters ? (
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={handleResetFilters}
                    >
                      <RotateCcw className="h-4 w-4" />
                      <span>Reset Filter</span>
                    </Button>
                  ) : canManage ? (
                    <Button size="sm" asChild>
                      <Link href={createHref}>
                        <Plus className="h-4 w-4" />
                        <span>
                          Catat {TRANSACTION_TYPE_LABELS[activeType]}
                        </span>
                      </Link>
                    </Button>
                  ) : undefined
                }
                filterArea={
                  <div className="flex flex-wrap items-center gap-2">
                    <Select
                      value={statusFilter}
                      onValueChange={(value) => {
                        setStatusFilter(value as "ALL" | TransactionStatus);
                        setPage(1);
                      }}
                    >
                      <SelectTrigger className="w-[140px]">
                        <SelectValue placeholder="Status" />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="ALL">Semua Status</SelectItem>
                        <SelectItem value="DRAFT">Draft</SelectItem>
                        <SelectItem value="POSTED">Posted</SelectItem>
                      </SelectContent>
                    </Select>

                    <div className="w-[155px]">
                      <DatePicker
                        value={parseYmdToDate(dateFrom)}
                        onChange={(date) => {
                          setDateFrom(date ? formatDateToYmdJakarta(date) : "");
                          setPage(1);
                        }}
                        placeholder="Dari DD/MM/YYYY"
                      />
                    </div>

                    <div className="w-[155px]">
                      <DatePicker
                        value={parseYmdToDate(dateTo)}
                        onChange={(date) => {
                          setDateTo(date ? formatDateToYmdJakarta(date) : "");
                          setPage(1);
                        }}
                        placeholder="Sampai DD/MM/YYYY"
                      />
                    </div>

                    {hasActiveFilters ? (
                      <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={handleResetFilters}
                      >
                        <RotateCcw className="h-4 w-4" />
                        <span>Reset</span>
                      </Button>
                    ) : null}
                  </div>
                }
                pagination={
                  meta
                    ? {
                        page: meta.current_page,
                        pageSize: meta.per_page,
                        totalItems: meta.total,
                        onPageChange: (nextPage) => setPage(nextPage),
                      }
                    : undefined
                }
              >
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>No. Transaksi</TableHead>
                      <TableHead>
                        <SortableHeader
                          label="Tanggal"
                          direction={sortDirection}
                          onSort={toggleDateSort}
                        />
                      </TableHead>
                      <TableHead>Keterangan</TableHead>
                      <TableHead>
                        {activeType === "TRANSFER"
                          ? "Alur Akun"
                          : "Kategori & Kas/Bank"}
                      </TableHead>
                      <TableHead className="text-right">Jumlah</TableHead>
                      <TableHead>Status</TableHead>
                      <TableHead className="text-right">Aksi</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {transactions.map((trx) => (
                      <TableRow key={trx.id}>
                        <TableCell className="whitespace-nowrap font-mono text-xs">
                          {trx.transaction_number ?? (
                            <span className="text-muted-foreground">
                              Draft
                            </span>
                          )}
                        </TableCell>
                        <TableCell className="whitespace-nowrap text-sm">
                          {formatDateId(trx.transaction_date)}
                        </TableCell>
                        <TableCell className="max-w-[260px]">
                          <p className="truncate font-medium text-foreground">
                            {trx.description || "-"}
                          </p>
                          {trx.reference_number ? (
                            <p className="truncate text-xs text-muted-foreground">
                              Ref: {trx.reference_number}
                            </p>
                          ) : null}
                        </TableCell>
                        <TableCell className="text-sm">
                          {trx.transaction_type === "TRANSFER" ? (
                            <div className="space-y-0.5">
                              <p className="font-medium text-foreground">
                                {trx.source_account?.name ?? "-"} →{" "}
                                {trx.destination_account?.name ?? "-"}
                              </p>
                              <p className="text-xs text-muted-foreground">
                                Pemindahan saldo internal
                              </p>
                            </div>
                          ) : (
                            <div className="space-y-0.5">
                              <p className="font-medium text-foreground">
                                {trx.category?.name ?? "-"}
                              </p>
                              <p className="text-xs text-muted-foreground">
                                {trx.cash_bank_account?.name ?? "-"}
                                {trx.payment_method?.name
                                  ? ` · ${trx.payment_method.name}`
                                  : ""}
                              </p>
                            </div>
                          )}
                        </TableCell>
                        <TableCell className="whitespace-nowrap text-right font-semibold tabular-nums">
                          {formatIdr(trx.amount)}
                        </TableCell>
                        <TableCell>
                          <TransactionStatusBadge
                            status={trx.status}
                            isReversed={Boolean(trx.journal_entry?.is_reversed)}
                          />
                        </TableCell>
                        <TableCell className="whitespace-nowrap text-right">
                          <div className="inline-flex items-center justify-end gap-1">
                            <Button
                              variant="ghost"
                              size="sm"
                              asChild
                              title="Lihat Detail"
                            >
                              <Link href={`/transactions/${trx.id}`}>
                                <Eye className="h-4 w-4" />
                                <span className="sr-only sm:not-sr-only">
                                  Detail
                                </span>
                              </Link>
                            </Button>

                            {canManage && trx.status === "DRAFT" ? (
                              <>
                                <Button
                                  type="button"
                                  variant="ghost"
                                  size="sm"
                                  onClick={() => openPostConfirmation(trx)}
                                  title="Posting Transaksi"
                                >
                                  <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                                  <span className="sr-only">Posting</span>
                                </Button>
                                <Button
                                  type="button"
                                  variant="ghost"
                                  size="sm"
                                  onClick={() => setDeleteTarget(trx)}
                                  title="Hapus Draft"
                                >
                                  <Trash2 className="h-4 w-4 text-destructive" />
                                  <span className="sr-only">Hapus</span>
                                </Button>
                              </>
                            ) : null}
                          </div>
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </DataTableShell>
            </CardContent>
          </Card>

          <ConfirmDeleteDialog
            open={Boolean(deleteTarget)}
            onOpenChange={(open) => {
              if (!open) setDeleteTarget(null);
            }}
            title="Hapus Draft Transaksi"
            description={`Apakah Anda yakin ingin menghapus draft transaksi ${deleteTarget?.transaction_number ?? ""} senilai ${deleteTarget ? formatIdr(deleteTarget.amount) : ""}?`}
            warningText="Hanya transaksi berstatus Draft yang dapat dihapus. Tindakan ini tidak dapat dibatalkan."
            onConfirm={async () => {
              if (!deleteTarget) return;
              await deleteTransactionRequest(
                currentWorkspace.id,
                deleteTarget.id,
              );
              await refetch();
              return "Draft transaksi berhasil dihapus.";
            }}
          />

          <PostingConfirmationDialog
            open={Boolean(postTarget)}
            onOpenChange={(open) => {
              if (!open) setPostTarget(null);
            }}
            title="Konfirmasi Posting Transaksi"
            description="Setelah diposting, transaksi akan menghasilkan jurnal akuntansi resmi dan tidak dapat diubah atau dihapus lagi."
            summaryItems={
              postTarget
                ? [
                    {
                      label: "Jenis",
                      value:
                        TRANSACTION_TYPE_LABELS[postTarget.transaction_type],
                    },
                    {
                      label: "Tanggal",
                      value: formatDateId(postTarget.transaction_date),
                    },
                    {
                      label: "Jumlah",
                      value: formatIdr(postTarget.amount),
                    },
                  ]
                : []
            }
            onConfirm={async () => {
              if (!postTarget) return;
              const response = await postTransactionRequest(
                currentWorkspace.id,
                postTarget.id,
                postIdempotencyKey || undefined,
              );
              await refetch();
              return `Transaksi ${response.transaction.transaction_number ?? ""} berhasil diposting.`;
            }}
          />
        </div>
      ) : null}
    </TransactionPageShell>
  );
}

export default function TransactionsPage() {
  return (
    <React.Suspense
      fallback={
        <TransactionPageShell
          title="Daftar Transaksi"
          description="Memuat daftar transaksi..."
          breadcrumbLabel="Daftar Transaksi"
          parentBreadcrumb={{ label: "Daftar Transaksi", href: "/transactions" }}
        >
          <div className="h-48 animate-pulse rounded-lg border border-border bg-muted/40" />
        </TransactionPageShell>
      }
    >
      <TransactionsListContent />
    </React.Suspense>
  );
}
