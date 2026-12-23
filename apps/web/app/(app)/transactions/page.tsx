"use client";

import * as React from "react";
import Link from "next/link";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import {
  ArrowLeftRight,
  BookOpen,
  CheckCircle2,
  Eye,
  Filter,
  Pencil,
  Plus,
  RotateCcw,
  Trash2,
  TrendingDown,
  TrendingUp,
} from "lucide-react";
import { ConfirmDeleteDialog } from "@/components/master-data/confirm-delete-dialog";
import { CurrencyInput } from "@/components/patterns/currency-input";
import {
  DataTableShell,
  SortableHeader,
  type SortDirection,
} from "@/components/patterns/data-table-shell";
import { useWorkspace } from "@/components/providers/workspace-provider";
import { PostingConfirmationDialog } from "@/components/transactions/posting-confirmation-dialog";
import { TransactionPageShell } from "@/components/transactions/transaction-page-shell";
import { TransactionStatusBadge } from "@/components/transactions/transaction-status-badge";
import { Badge } from "@/components/ui/badge";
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
import { useWorkspaceQuery } from "@/hooks/use-workspace-resource";
import {
  deleteJournalRequest,
  deleteTransactionRequest,
  generateIdempotencyKey,
  listCashBankAccountsRequest,
  listCategoriesRequest,
  listRelatedPartiesRequest,
  listTransactionsRequest,
  listWorkspaceMembersRequest,
  postJournalRequest,
  postTransactionRequest,
} from "@/lib/api-client";
import {
  formatDateId,
  formatDateToYmdJakarta,
  formatIdr,
  parseDecimalToCents,
  parseYmdToDate,
} from "@/lib/format";
import {
  canActorManageTransactions,
  canActorViewMembers,
} from "@/lib/roles";
import {
  buildUnifiedFilterSearchParams,
  UNIFIED_TRANSACTION_TYPE_LABELS,
} from "@/lib/transactions";
import type {
  UnifiedTransactionItem,
  UnifiedTransactionStatusFilter,
  UnifiedTransactionType,
} from "@/types/transaction";

function isValidUnifiedType(
  value: string | null,
): value is UnifiedTransactionType {
  return (
    value === "INCOME" ||
    value === "EXPENSE" ||
    value === "TRANSFER" ||
    value === "GENERAL_JOURNAL"
  );
}

function isValidUnifiedStatus(
  value: string | null,
): value is UnifiedTransactionStatusFilter {
  return value === "DRAFT" || value === "POSTED" || value === "REVERSED";
}

function TransactionsListContent() {
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();

  const { currentWorkspace } = useWorkspace();
  const actorRole = currentWorkspace?.current_user_role ?? null;
  const canManage = canActorManageTransactions(actorRole);
  const canViewMembers = canActorViewMembers(actorRole);

  // --- Initial Filter State from URL ---
  const [searchInput, setSearchInput] = React.useState(
    () => searchParams.get("search") ?? "",
  );
  const [debouncedSearch, setDebouncedSearch] = React.useState(
    () => searchParams.get("search") ?? "",
  );
  const [typeFilter, setTypeFilter] = React.useState<
    "ALL" | UnifiedTransactionType
  >(() => {
    const val = searchParams.get("type");
    return isValidUnifiedType(val) ? val : "ALL";
  });
  const [statusFilter, setStatusFilter] = React.useState<
    "ALL" | UnifiedTransactionStatusFilter
  >(() => {
    const val = searchParams.get("status");
    return isValidUnifiedStatus(val) ? val : "ALL";
  });
  const [dateFrom, setDateFrom] = React.useState(
    () => searchParams.get("date_from") ?? "",
  );
  const [dateTo, setDateTo] = React.useState(
    () => searchParams.get("date_to") ?? "",
  );
  const [minAmountInput, setMinAmountInput] = React.useState(
    () => searchParams.get("min_amount") ?? "",
  );
  const [maxAmountInput, setMaxAmountInput] = React.useState(
    () => searchParams.get("max_amount") ?? "",
  );
  const [debouncedMinAmount, setDebouncedMinAmount] = React.useState(
    () => searchParams.get("min_amount") ?? "",
  );
  const [debouncedMaxAmount, setDebouncedMaxAmount] = React.useState(
    () => searchParams.get("max_amount") ?? "",
  );
  const [categoryId, setCategoryId] = React.useState(
    () => searchParams.get("category_id") ?? "ALL",
  );
  const [cashBankId, setCashBankId] = React.useState(
    () => searchParams.get("cash_bank_account_id") ?? "ALL",
  );
  const [relatedPartyId, setRelatedPartyId] = React.useState(
    () => searchParams.get("related_party_id") ?? "ALL",
  );
  const [createdById, setCreatedById] = React.useState(
    () => searchParams.get("created_by") ?? "ALL",
  );
  const [showAdvancedFilters, setShowAdvancedFilters] = React.useState(() =>
    Boolean(
      searchParams.get("min_amount") ||
        searchParams.get("max_amount") ||
        searchParams.get("category_id") ||
        searchParams.get("cash_bank_account_id") ||
        searchParams.get("related_party_id") ||
        searchParams.get("created_by"),
    ),
  );
  const [sortBy, setSortBy] = React.useState<
    "transaction_date" | "amount" | "transaction_number"
  >("transaction_date");
  const [sortDirection, setSortDirection] =
    React.useState<SortDirection>("desc");
  const [page, setPage] = React.useState(() => {
    const raw = Number(searchParams.get("page") ?? "1");
    return Number.isInteger(raw) && raw > 0 ? raw : 1;
  });

  const [deleteTarget, setDeleteTarget] =
    React.useState<UnifiedTransactionItem | null>(null);
  const [postTarget, setPostTarget] =
    React.useState<UnifiedTransactionItem | null>(null);
  const [postIdempotencyKey, setPostIdempotencyKey] = React.useState("");

  // Debounce search & amount filters
  React.useEffect(() => {
    const handle = window.setTimeout(() => {
      setDebouncedSearch(searchInput.trim());
      setPage(1);
    }, 300);
    return () => window.clearTimeout(handle);
  }, [searchInput]);

  React.useEffect(() => {
    const handle = window.setTimeout(() => {
      setDebouncedMinAmount(minAmountInput.trim());
      setDebouncedMaxAmount(maxAmountInput.trim());
      setPage(1);
    }, 350);
    return () => window.clearTimeout(handle);
  }, [minAmountInput, maxAmountInput]);

  // Reset workspace-scoped IDs when active workspace changes
  const prevWorkspaceIdRef = React.useRef<string | undefined>(
    currentWorkspace?.id,
  );
  React.useEffect(() => {
    if (
      prevWorkspaceIdRef.current &&
      currentWorkspace?.id &&
      prevWorkspaceIdRef.current !== currentWorkspace.id
    ) {
      setCategoryId("ALL");
      setCashBankId("ALL");
      setRelatedPartyId("ALL");
      setCreatedById("ALL");
      setPage(1);
    }
    prevWorkspaceIdRef.current = currentWorkspace?.id;
  }, [currentWorkspace?.id]);

  // Validate amount range before querying
  const amountRangeError = React.useMemo(() => {
    if (!debouncedMinAmount || !debouncedMaxAmount) {
      return null;
    }
    const minCents = parseDecimalToCents(debouncedMinAmount);
    const maxCents = parseDecimalToCents(debouncedMaxAmount);
    if (minCents !== null && maxCents !== null && maxCents < minCents) {
      return "Jumlah maksimum harus lebih besar atau sama dengan jumlah minimum.";
    }
    return null;
  }, [debouncedMinAmount, debouncedMaxAmount]);

  const dateRangeError = React.useMemo(() => {
    if (dateFrom && dateTo && dateTo < dateFrom) {
      return "Tanggal akhir tidak boleh lebih awal dari tanggal mulai.";
    }
    return null;
  }, [dateFrom, dateTo]);

  // Sync active filters to URL for back-navigation persistence
  React.useEffect(() => {
    const nextParams = buildUnifiedFilterSearchParams({
      search: debouncedSearch || undefined,
      type: typeFilter === "ALL" ? undefined : typeFilter,
      status: statusFilter === "ALL" ? undefined : statusFilter,
      date_from: dateFrom || undefined,
      date_to: dateTo || undefined,
      min_amount: debouncedMinAmount || undefined,
      max_amount: debouncedMaxAmount || undefined,
      category_id: categoryId === "ALL" ? undefined : categoryId,
      cash_bank_account_id: cashBankId === "ALL" ? undefined : cashBankId,
      related_party_id: relatedPartyId === "ALL" ? undefined : relatedPartyId,
      created_by: createdById === "ALL" ? undefined : createdById,
      page,
    });
    const nextQuery = nextParams.toString();
    const currentQuery = searchParams.toString();
    if (nextQuery !== currentQuery) {
      router.replace(nextQuery ? `${pathname}?${nextQuery}` : pathname, {
        scroll: false,
      });
    }
  }, [
    debouncedSearch,
    typeFilter,
    statusFilter,
    dateFrom,
    dateTo,
    debouncedMinAmount,
    debouncedMaxAmount,
    categoryId,
    cashBankId,
    relatedPartyId,
    createdById,
    page,
    pathname,
    router,
    searchParams,
  ]);

  // Load filter options (server-scoped master data)
  const categoriesFetcher = React.useCallback(
    (workspaceId: string, signal: AbortSignal) =>
      listCategoriesRequest(workspaceId, { per_page: 100 }, signal),
    [],
  );
  const { data: categoriesData } = useWorkspaceQuery({
    enabled: Boolean(currentWorkspace?.id),
    fetcher: categoriesFetcher,
  });

  const cashBankFetcher = React.useCallback(
    (workspaceId: string, signal: AbortSignal) =>
      listCashBankAccountsRequest(workspaceId, { per_page: 100 }, signal),
    [],
  );
  const { data: cashBankData } = useWorkspaceQuery({
    enabled: Boolean(currentWorkspace?.id),
    fetcher: cashBankFetcher,
  });

  const partiesFetcher = React.useCallback(
    (workspaceId: string, signal: AbortSignal) =>
      listRelatedPartiesRequest(workspaceId, { per_page: 100 }, signal),
    [],
  );
  const { data: partiesData } = useWorkspaceQuery({
    enabled: Boolean(currentWorkspace?.id),
    fetcher: partiesFetcher,
  });

  const membersFetcher = React.useCallback(
    (workspaceId: string, signal: AbortSignal) =>
      listWorkspaceMembersRequest(workspaceId, signal),
    [],
  );
  const { data: membersData } = useWorkspaceQuery({
    enabled: Boolean(currentWorkspace?.id && canViewMembers),
    fetcher: membersFetcher,
  });

  const unifiedFetcher = React.useCallback(
    (workspaceId: string, signal: AbortSignal) =>
      listTransactionsRequest(
        workspaceId,
        {
          search: debouncedSearch || undefined,
          type: typeFilter === "ALL" ? undefined : typeFilter,
          status: statusFilter === "ALL" ? undefined : statusFilter,
          date_from: dateFrom || undefined,
          date_to: dateTo || undefined,
          min_amount: debouncedMinAmount || undefined,
          max_amount: debouncedMaxAmount || undefined,
          category_id: categoryId === "ALL" ? undefined : categoryId,
          cash_bank_account_id: cashBankId === "ALL" ? undefined : cashBankId,
          related_party_id:
            relatedPartyId === "ALL" ? undefined : relatedPartyId,
          created_by: createdById === "ALL" ? undefined : createdById,
          sort_by: sortBy,
          sort_direction: (sortDirection ?? "desc") as "asc" | "desc",
          page,
          per_page: 15,
        },
        signal,
      ),
    [
      debouncedSearch,
      typeFilter,
      statusFilter,
      dateFrom,
      dateTo,
      debouncedMinAmount,
      debouncedMaxAmount,
      categoryId,
      cashBankId,
      relatedPartyId,
      createdById,
      sortBy,
      sortDirection,
      page,
    ],
  );

  const { data, isLoading, error, refetch } = useWorkspaceQuery({
    enabled: Boolean(
      currentWorkspace?.id && !amountRangeError && !dateRangeError,
    ),
    defaultErrorMessage: "Gagal memuat daftar transaksi.",
    fetcher: unifiedFetcher,
  });

  const transactions = data?.transactions ?? [];
  const meta = data?.meta;

  const hasActiveFilters = Boolean(
    searchInput ||
      typeFilter !== "ALL" ||
      statusFilter !== "ALL" ||
      dateFrom ||
      dateTo ||
      minAmountInput ||
      maxAmountInput ||
      categoryId !== "ALL" ||
      cashBankId !== "ALL" ||
      relatedPartyId !== "ALL" ||
      createdById !== "ALL",
  );

  const handleResetFilters = () => {
    setSearchInput("");
    setDebouncedSearch("");
    setTypeFilter("ALL");
    setStatusFilter("ALL");
    setDateFrom("");
    setDateTo("");
    setMinAmountInput("");
    setMaxAmountInput("");
    setDebouncedMinAmount("");
    setDebouncedMaxAmount("");
    setCategoryId("ALL");
    setCashBankId("ALL");
    setRelatedPartyId("ALL");
    setCreatedById("ALL");
    setPage(1);
  };

  const handleSort = (
    column: "transaction_date" | "amount" | "transaction_number",
  ) => {
    if (sortBy === column) {
      setSortDirection((prev) => (prev === "desc" ? "asc" : "desc"));
    } else {
      setSortBy(column);
      setSortDirection("desc");
    }
    setPage(1);
  };

  const openPostConfirmation = (trx: UnifiedTransactionItem) => {
    setPostIdempotencyKey(generateIdempotencyKey());
    setPostTarget(trx);
  };

  const getDetailHref = (trx: UnifiedTransactionItem): string => {
    return trx.record_source === "GENERAL_JOURNAL"
      ? `/transactions/${trx.id}?source=journal`
      : `/transactions/${trx.id}`;
  };

  const getEditHref = (trx: UnifiedTransactionItem): string => {
    return trx.record_source === "GENERAL_JOURNAL"
      ? `/journals?edit=${trx.id}`
      : `/transactions/${trx.id}?edit=1`;
  };

  return (
    <TransactionPageShell
      title="Daftar Transaksi"
      description="Tampilan terpadu seluruh transaksi pemasukan, pengeluaran, transfer, dan jurnal umum workspace."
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
            <Button size="sm" variant="outline" asChild>
              <Link href="/journals">
                <BookOpen className="h-4 w-4" />
                <span>Jurnal Umum</span>
              </Link>
            </Button>
          </div>
        ) : undefined
      }
    >
      {currentWorkspace ? (
        <div className="space-y-4">
          <Card>
            <CardContent className="space-y-4 pt-6">
              {dateRangeError || amountRangeError ? (
                <p
                  role="alert"
                  className="rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2 text-xs font-medium text-destructive"
                >
                  {dateRangeError ?? amountRangeError}
                </p>
              ) : null}

              <DataTableShell
                searchValue={searchInput}
                onSearchChange={(val) => setSearchInput(val)}
                searchPlaceholder="Cari nomor transaksi, keterangan, referensi, atau pihak terkait..."
                isLoading={isLoading}
                loadingRowCount={6}
                loadingColumnCount={10}
                isError={Boolean(error)}
                errorMessage={error ?? undefined}
                onRetry={() => void refetch()}
                isEmpty={!isLoading && !error && transactions.length === 0}
                emptyTitle="Belum ada transaksi yang sesuai"
                emptyDescription={
                  hasActiveFilters
                    ? "Tidak ada transaksi yang cocok dengan kombinasi filter Anda. Ubah atau reset filter untuk melihat data."
                    : "Catat pemasukan, pengeluaran, transfer, atau jurnal umum pertama untuk workspace ini."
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
                      <Link href="/transactions/income">
                        <Plus className="h-4 w-4" />
                        <span>Catat Pemasukan</span>
                      </Link>
                    </Button>
                  ) : undefined
                }
                filterArea={
                  <div className="flex flex-col gap-3">
                    <div className="flex flex-wrap items-center gap-2">
                      <Select
                        value={typeFilter}
                        onValueChange={(value) => {
                          setTypeFilter(
                            value as "ALL" | UnifiedTransactionType,
                          );
                          setPage(1);
                        }}
                      >
                        <SelectTrigger className="w-[160px]">
                          <SelectValue placeholder="Jenis" />
                        </SelectTrigger>
                        <SelectContent>
                          <SelectItem value="ALL">Semua Jenis</SelectItem>
                          <SelectItem value="INCOME">Pemasukan</SelectItem>
                          <SelectItem value="EXPENSE">Pengeluaran</SelectItem>
                          <SelectItem value="TRANSFER">Transfer</SelectItem>
                          <SelectItem value="GENERAL_JOURNAL">
                            Jurnal Umum
                          </SelectItem>
                        </SelectContent>
                      </Select>

                      <Select
                        value={statusFilter}
                        onValueChange={(value) => {
                          setStatusFilter(
                            value as "ALL" | UnifiedTransactionStatusFilter,
                          );
                          setPage(1);
                        }}
                      >
                        <SelectTrigger className="w-[150px]">
                          <SelectValue placeholder="Status" />
                        </SelectTrigger>
                        <SelectContent>
                          <SelectItem value="ALL">Semua Status</SelectItem>
                          <SelectItem value="DRAFT">Draft</SelectItem>
                          <SelectItem value="POSTED">Diposting</SelectItem>
                          <SelectItem value="REVERSED">Dibalikkan</SelectItem>
                        </SelectContent>
                      </Select>

                      <div className="w-[155px]">
                        <DatePicker
                          value={parseYmdToDate(dateFrom)}
                          onChange={(date) => {
                            setDateFrom(
                              date ? formatDateToYmdJakarta(date) : "",
                            );
                            setPage(1);
                          }}
                          placeholder="Mulai DD/MM/YYYY"
                        />
                      </div>

                      <div className="w-[155px]">
                        <DatePicker
                          value={parseYmdToDate(dateTo)}
                          onChange={(date) => {
                            setDateTo(date ? formatDateToYmdJakarta(date) : "");
                            setPage(1);
                          }}
                          placeholder="Akhir DD/MM/YYYY"
                        />
                      </div>

                      <Button
                        type="button"
                        variant={showAdvancedFilters ? "secondary" : "outline"}
                        size="sm"
                        onClick={() =>
                          setShowAdvancedFilters((prev) => !prev)
                        }
                      >
                        <Filter className="h-4 w-4" />
                        <span>Filter Lanjutan</span>
                      </Button>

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

                    {showAdvancedFilters ? (
                      <div className="grid grid-cols-1 gap-2 rounded-lg border border-border bg-muted/20 p-3 sm:grid-cols-2 lg:grid-cols-6">
                        <div className="space-y-1">
                          <span className="text-xs text-muted-foreground">
                            Jumlah Minimum
                          </span>
                          <CurrencyInput
                            value={minAmountInput}
                            onValueChange={setMinAmountInput}
                            placeholder="Min Rp 0"
                          />
                        </div>

                        <div className="space-y-1">
                          <span className="text-xs text-muted-foreground">
                            Jumlah Maksimum
                          </span>
                          <CurrencyInput
                            value={maxAmountInput}
                            onValueChange={setMaxAmountInput}
                            placeholder="Maks Rp -"
                          />
                        </div>

                        <div className="space-y-1">
                          <span className="text-xs text-muted-foreground">
                            Kategori
                          </span>
                          <Select
                            value={categoryId}
                            onValueChange={(value) => {
                              setCategoryId(value);
                              setPage(1);
                            }}
                          >
                            <SelectTrigger>
                              <SelectValue placeholder="Semua Kategori" />
                            </SelectTrigger>
                            <SelectContent>
                              <SelectItem value="ALL">
                                Semua Kategori
                              </SelectItem>
                              {(categoriesData?.categories ?? []).map((cat) => (
                                <SelectItem key={cat.id} value={cat.id}>
                                  {cat.name} (
                                  {cat.type === "INCOME"
                                    ? "Pemasukan"
                                    : "Pengeluaran"}
                                  )
                                </SelectItem>
                              ))}
                            </SelectContent>
                          </Select>
                        </div>

                        <div className="space-y-1">
                          <span className="text-xs text-muted-foreground">
                            Akun Kas & Bank
                          </span>
                          <Select
                            value={cashBankId}
                            onValueChange={(value) => {
                              setCashBankId(value);
                              setPage(1);
                            }}
                          >
                            <SelectTrigger>
                              <SelectValue placeholder="Semua Akun" />
                            </SelectTrigger>
                            <SelectContent>
                              <SelectItem value="ALL">Semua Akun</SelectItem>
                              {(cashBankData?.cash_bank_accounts ?? []).map(
                                (cb) => (
                                  <SelectItem key={cb.id} value={cb.id}>
                                    {cb.name}
                                  </SelectItem>
                                ),
                              )}
                            </SelectContent>
                          </Select>
                        </div>

                        <div className="space-y-1">
                          <span className="text-xs text-muted-foreground">
                            Pihak Terkait
                          </span>
                          <Select
                            value={relatedPartyId}
                            onValueChange={(value) => {
                              setRelatedPartyId(value);
                              setPage(1);
                            }}
                          >
                            <SelectTrigger>
                              <SelectValue placeholder="Semua Pihak" />
                            </SelectTrigger>
                            <SelectContent>
                              <SelectItem value="ALL">Semua Pihak</SelectItem>
                              {(partiesData?.parties ?? []).map(
                                (party) => (
                                  <SelectItem key={party.id} value={party.id}>
                                    {party.name}
                                  </SelectItem>
                                ),
                              )}
                            </SelectContent>
                          </Select>
                        </div>

                        {canViewMembers ? (
                          <div className="space-y-1">
                            <span className="text-xs text-muted-foreground">
                              Dibuat Oleh
                            </span>
                            <Select
                              value={createdById}
                              onValueChange={(value) => {
                                setCreatedById(value);
                                setPage(1);
                              }}
                            >
                              <SelectTrigger>
                                <SelectValue placeholder="Semua Pembuat" />
                              </SelectTrigger>
                              <SelectContent>
                                <SelectItem value="ALL">
                                  Semua Pembuat
                                </SelectItem>
                                {(membersData?.members ?? []).map((member) => (
                                  <SelectItem
                                    key={member.user_id}
                                    value={member.user_id}
                                  >
                                    {member.user?.name ?? member.user_id}
                                  </SelectItem>
                                ))}
                              </SelectContent>
                            </Select>
                          </div>
                        ) : null}
                      </div>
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
                      <TableHead>
                        <SortableHeader
                          label="Nomor Transaksi"
                          direction={
                            sortBy === "transaction_number"
                              ? sortDirection
                              : null
                          }
                          onSort={() => handleSort("transaction_number")}
                        />
                      </TableHead>
                      <TableHead>
                        <SortableHeader
                          label="Tanggal"
                          direction={
                            sortBy === "transaction_date" ? sortDirection : null
                          }
                          onSort={() => handleSort("transaction_date")}
                        />
                      </TableHead>
                      <TableHead>Jenis</TableHead>
                      <TableHead>Keterangan</TableHead>
                      <TableHead>Kategori</TableHead>
                      <TableHead>Akun</TableHead>
                      <TableHead className="text-right">
                        <SortableHeader
                          label="Jumlah"
                          direction={
                            sortBy === "amount" ? sortDirection : null
                          }
                          onSort={() => handleSort("amount")}
                          className="ml-auto"
                        />
                      </TableHead>
                      <TableHead>Status</TableHead>
                      <TableHead>Dibuat Oleh</TableHead>
                      <TableHead className="text-right">Aksi</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {transactions.map((trx) => {
                      const isReversed = Boolean(
                        trx.is_reversed || trx.journal_entry?.is_reversed,
                      );
                      const reversalJournalId =
                        trx.journal_entry?.reversal_journal_id ?? null;

                      return (
                        <TableRow
                          key={`${trx.record_source}-${trx.id}`}
                        >
                          <TableCell className="whitespace-nowrap">
                            <div className="space-y-1">
                              <span className="font-mono text-xs font-medium">
                                {trx.transaction_number ?? (
                                  <span className="text-muted-foreground">
                                    Draft
                                  </span>
                                )}
                              </span>
                              {trx.is_reversal ? (
                                <div>
                                  <Badge
                                    variant="secondary"
                                    className="text-[10px]"
                                  >
                                    Pembalik
                                  </Badge>
                                </div>
                              ) : null}
                            </div>
                          </TableCell>
                          <TableCell className="whitespace-nowrap text-sm tabular-nums-finance">
                            {formatDateId(trx.transaction_date)}
                          </TableCell>
                          <TableCell className="whitespace-nowrap">
                            <Badge variant="outline">
                              {UNIFIED_TRANSACTION_TYPE_LABELS[
                                trx.transaction_type
                              ] ?? trx.transaction_type_label}
                            </Badge>
                          </TableCell>
                          <TableCell className="max-w-[240px]">
                            <p className="truncate font-medium text-foreground">
                              {trx.description || "-"}
                            </p>
                            <div className="flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground">
                              {trx.reference_number ? (
                                <span>Ref: {trx.reference_number}</span>
                              ) : null}
                              {trx.related_party?.name ? (
                                <span>· {trx.related_party.name}</span>
                              ) : null}
                            </div>
                          </TableCell>
                          <TableCell className="whitespace-nowrap text-sm">
                            {trx.category?.name ?? "-"}
                          </TableCell>
                          <TableCell className="max-w-[220px]">
                            <p className="truncate text-sm text-foreground">
                              {trx.account_summary || "-"}
                            </p>
                            {trx.payment_method?.name ? (
                              <p className="truncate text-xs text-muted-foreground">
                                {trx.payment_method.name}
                              </p>
                            ) : null}
                          </TableCell>
                          <TableCell className="whitespace-nowrap text-right font-semibold tabular-nums-finance">
                            {formatIdr(trx.amount)}
                          </TableCell>
                          <TableCell>
                            <TransactionStatusBadge
                              status={trx.status}
                              isReversed={isReversed}
                            />
                          </TableCell>
                          <TableCell className="whitespace-nowrap text-sm text-muted-foreground">
                            {trx.creator?.name ?? "-"}
                          </TableCell>
                          <TableCell className="whitespace-nowrap text-right">
                            <div className="inline-flex items-center justify-end gap-1">
                              <Button
                                variant="ghost"
                                size="sm"
                                asChild
                                title="Lihat Detail"
                              >
                                <Link href={getDetailHref(trx)}>
                                  <Eye className="h-4 w-4" />
                                  <span className="sr-only sm:not-sr-only">
                                    Detail
                                  </span>
                                </Link>
                              </Button>

                              {canManage && trx.status === "DRAFT" ? (
                                <>
                                  <Button
                                    variant="ghost"
                                    size="sm"
                                    asChild
                                    title="Ubah Draft"
                                  >
                                    <Link href={getEditHref(trx)}>
                                      <Pencil className="h-4 w-4" />
                                      <span className="sr-only">Ubah</span>
                                    </Link>
                                  </Button>
                                  <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => openPostConfirmation(trx)}
                                    title="Posting"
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

                              {trx.status === "POSTED" && trx.journal_entry_id ? (
                                <Button
                                  variant="ghost"
                                  size="sm"
                                  asChild
                                  title={
                                    isReversed
                                      ? "Lihat Jurnal Asal"
                                      : "Lihat Jurnal"
                                  }
                                >
                                  <Link
                                    href={`/journals?detail=${trx.journal_entry_id}`}
                                  >
                                    <BookOpen className="h-4 w-4" />
                                    <span className="sr-only">
                                      {isReversed
                                        ? "Lihat Jurnal Asal"
                                        : "Lihat Jurnal"}
                                    </span>
                                  </Link>
                                </Button>
                              ) : null}

                              {isReversed && reversalJournalId ? (
                                <Button
                                  variant="ghost"
                                  size="sm"
                                  asChild
                                  title="Lihat Jurnal Pembalik"
                                >
                                  <Link
                                    href={`/journals?detail=${reversalJournalId}`}
                                  >
                                    <RotateCcw className="h-4 w-4 text-amber-600" />
                                    <span className="sr-only">
                                      Lihat Jurnal Pembalik
                                    </span>
                                  </Link>
                                </Button>
                              ) : null}
                            </div>
                          </TableCell>
                        </TableRow>
                      );
                    })}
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
            title={
              deleteTarget?.record_source === "GENERAL_JOURNAL"
                ? "Hapus Draft Jurnal Umum"
                : "Hapus Draft Transaksi"
            }
            description={`Apakah Anda yakin ingin menghapus draft ${
              deleteTarget?.transaction_number ?? deleteTarget?.description ?? ""
            } senilai ${deleteTarget ? formatIdr(deleteTarget.amount) : ""}?`}
            warningText="Hanya catatan berstatus Draft yang dapat dihapus. Tindakan ini tidak dapat dibatalkan."
            onConfirm={async () => {
              if (!deleteTarget) return;
              if (deleteTarget.record_source === "GENERAL_JOURNAL") {
                await deleteJournalRequest(
                  currentWorkspace.id,
                  deleteTarget.id,
                );
              } else {
                await deleteTransactionRequest(
                  currentWorkspace.id,
                  deleteTarget.id,
                );
              }
              await refetch();
              return "Draft berhasil dihapus.";
            }}
          />

          <PostingConfirmationDialog
            open={Boolean(postTarget)}
            onOpenChange={(open) => {
              if (!open) setPostTarget(null);
            }}
            title={
              postTarget?.record_source === "GENERAL_JOURNAL"
                ? "Konfirmasi Posting Jurnal"
                : "Konfirmasi Posting Transaksi"
            }
            description="Setelah diposting, transaksi menghasilkan jurnal resmi yang bersifat permanen dan tidak dapat diubah atau dihapus lagi."
            summaryItems={
              postTarget
                ? [
                    {
                      label: "Jenis",
                      value:
                        UNIFIED_TRANSACTION_TYPE_LABELS[
                          postTarget.transaction_type
                        ],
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
              if (postTarget.record_source === "GENERAL_JOURNAL") {
                const res = await postJournalRequest(
                  currentWorkspace.id,
                  postTarget.id,
                  postIdempotencyKey || undefined,
                );
                await refetch();
                return `Jurnal ${res.journal.journal_number ?? ""} berhasil diposting.`;
              }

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
          description="Memuat daftar transaksi terpadu..."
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
