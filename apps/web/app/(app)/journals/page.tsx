"use client";

import * as React from "react";
import { useSearchParams } from "next/navigation";
import {
  AlertCircle,
  AlertTriangle,
  BookOpen,
  CheckCircle2,
  Eye,
  Loader2,
  Pencil,
  Plus,
  RotateCcw,
  Save,
  Trash2,
  X,
} from "lucide-react";
import { toast } from "sonner";
import { ConfirmDeleteDialog } from "@/components/master-data/confirm-delete-dialog";
import { MasterDataFormDialog } from "@/components/master-data/master-data-form-dialog";
import {
  DataTableShell,
  SortableHeader,
  type SortDirection,
} from "@/components/patterns/data-table-shell";
import { FormFieldWrapper, FormGrid } from "@/components/patterns/form-field";
import { useAuth } from "@/components/providers/auth-provider";
import { useWorkspace } from "@/components/providers/workspace-provider";
import { JournalLinesEditor } from "@/components/transactions/journal-lines-editor";
import { PostingConfirmationDialog } from "@/components/transactions/posting-confirmation-dialog";
import { TransactionPageShell } from "@/components/transactions/transaction-page-shell";
import { TransactionStatusBadge } from "@/components/transactions/transaction-status-badge";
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
import { DatePicker } from "@/components/ui/date-picker";
import { Input } from "@/components/ui/input";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Skeleton } from "@/components/ui/skeleton";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { Textarea } from "@/components/ui/textarea";
import { useWorkspaceQuery } from "@/hooks/use-workspace-resource";
import {
  ApiError,
  createJournalRequest,
  deleteJournalRequest,
  generateIdempotencyKey,
  getJournalRequest,
  listAccountsRequest,
  listJournalsRequest,
  postJournalRequest,
  updateJournalRequest,
} from "@/lib/api-client";
import {
  formatDateId,
  formatDateToYmdJakarta,
  formatIdr,
  parseYmdToDate,
} from "@/lib/format";
import { canActorManageTransactions } from "@/lib/roles";
import {
  calculateJournalBalance,
  validateJournalForm,
  type JournalDraftLineInput,
  type JournalValidationResult,
} from "@/lib/transactions";
import type {
  JournalEntry,
  JournalPayload,
  JournalStatus,
} from "@/types/transaction";

function createEmptyJournalLines(): JournalDraftLineInput[] {
  return [
    { account_id: "", description: "", debit: "0", credit: "0" },
    { account_id: "", description: "", debit: "0", credit: "0" },
  ];
}

function mapJournalToLinesInput(
  journal: JournalEntry,
): JournalDraftLineInput[] {
  if (!journal.lines || journal.lines.length === 0) {
    return createEmptyJournalLines();
  }
  return journal.lines.map((line) => ({
    account_id: line.account_id,
    description: line.description ?? "",
    debit: line.debit,
    credit: line.credit,
  }));
}

function JournalsPageContent() {
  const searchParams = useSearchParams();
  const detailQueryId = searchParams.get("detail");
  const editQueryId = searchParams.get("edit");

  const { refreshUser } = useAuth();
  const { currentWorkspace } = useWorkspace();
  const canManage = canActorManageTransactions(
    currentWorkspace?.current_user_role,
  );

  // --- List State ---
  const [searchInput, setSearchInput] = React.useState("");
  const [debouncedSearch, setDebouncedSearch] = React.useState("");
  const [statusFilter, setStatusFilter] = React.useState<"ALL" | JournalStatus>(
    "ALL",
  );
  const [dateFrom, setDateFrom] = React.useState("");
  const [dateTo, setDateTo] = React.useState("");
  const [sortDirection, setSortDirection] =
    React.useState<SortDirection>("desc");
  const [page, setPage] = React.useState(1);

  // --- Editor Form State ---
  const [isFormOpen, setIsFormOpen] = React.useState(false);
  const [editingJournal, setEditingJournal] =
    React.useState<JournalEntry | null>(null);
  const [journalDate, setJournalDate] = React.useState<string>(() =>
    formatDateToYmdJakarta(new Date()),
  );
  const [referenceNumber, setReferenceNumber] = React.useState("");
  const [description, setDescription] = React.useState("");
  const [lines, setLines] = React.useState<JournalDraftLineInput[]>(() =>
    createEmptyJournalLines(),
  );
  const [formErrors, setFormErrors] = React.useState<JournalValidationResult>({
    headerErrors: {},
    lineErrors: {},
    hasErrors: false,
  });
  const [submitError, setSubmitError] = React.useState<string | null>(null);
  const [isSavingDraft, setIsSavingDraft] = React.useState(false);
  const [isLoadingEditJournal, setIsLoadingEditJournal] = React.useState(false);

  // --- Dialogs State ---
  const [detailJournalId, setDetailJournalId] = React.useState<string | null>(
    detailQueryId,
  );
  const [deleteTarget, setDeleteTarget] = React.useState<JournalEntry | null>(
    null,
  );
  const [postState, setPostState] = React.useState<{
    mode: "FORM" | "EXISTING";
    journal?: JournalEntry;
    payload?: JournalPayload;
    idempotencyKey: string;
  } | null>(null);

  React.useEffect(() => {
    if (detailQueryId) {
      setDetailJournalId(detailQueryId);
    }
  }, [detailQueryId]);

  const handledEditQueryRef = React.useRef<string | null>(null);
  React.useEffect(() => {
    if (
      editQueryId &&
      currentWorkspace?.id &&
      canManage &&
      handledEditQueryRef.current !== `${currentWorkspace.id}:${editQueryId}`
    ) {
      handledEditQueryRef.current = `${currentWorkspace.id}:${editQueryId}`;
      void openEditForm({ id: editQueryId, status: "DRAFT" } as JournalEntry);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [editQueryId, currentWorkspace?.id, canManage]);

  React.useEffect(() => {
    const handle = window.setTimeout(() => {
      setDebouncedSearch(searchInput.trim());
      setPage(1);
    }, 300);
    return () => window.clearTimeout(handle);
  }, [searchInput]);

  React.useEffect(() => {
    setPage(1);
    setIsFormOpen(false);
    setEditingJournal(null);
    setDetailJournalId(null);
  }, [currentWorkspace?.id]);

  // --- Queries ---
  const listFetcher = React.useCallback(
    (workspaceId: string, signal: AbortSignal) =>
      listJournalsRequest(
        workspaceId,
        {
          search: debouncedSearch || undefined,
          status: statusFilter === "ALL" ? undefined : statusFilter,
          date_from: dateFrom || undefined,
          date_to: dateTo || undefined,
          sort_by: "journal_date",
          sort_direction: (sortDirection ?? "desc") as "asc" | "desc",
          page,
          per_page: 15,
        },
        signal,
      ),
    [debouncedSearch, statusFilter, dateFrom, dateTo, sortDirection, page],
  );

  const {
    data: listData,
    isLoading: isListLoading,
    error: listError,
    refetch: refetchList,
  } = useWorkspaceQuery({
    enabled: Boolean(currentWorkspace?.id),
    defaultErrorMessage: "Gagal memuat daftar jurnal umum.",
    fetcher: listFetcher,
  });

  const accountsFetcher = React.useCallback(
    (workspaceId: string, signal: AbortSignal) =>
      listAccountsRequest(
        workspaceId,
        { is_active: true, per_page: 100 },
        signal,
      ),
    [],
  );

  const {
    data: accountsData,
    isLoading: isAccountsLoading,
    error: accountsError,
  } = useWorkspaceQuery({
    enabled: Boolean(currentWorkspace?.id && canManage && isFormOpen),
    defaultErrorMessage: "Gagal memuat daftar akun COA aktif.",
    fetcher: accountsFetcher,
  });

  const detailFetcher = React.useCallback(
    (workspaceId: string, signal: AbortSignal) =>
      getJournalRequest(workspaceId, detailJournalId!, signal),
    [detailJournalId],
  );

  const {
    data: detailData,
    isLoading: isDetailLoading,
    error: detailError,
    refetch: refetchDetail,
  } = useWorkspaceQuery({
    enabled: Boolean(currentWorkspace?.id && detailJournalId),
    defaultErrorMessage: "Gagal memuat detail jurnal.",
    fetcher: detailFetcher,
  });

  const journals = listData?.journals ?? [];
  const meta = listData?.meta;
  const activeAccounts = React.useMemo(
    () => accountsData?.accounts ?? [],
    [accountsData],
  );
  const detailJournal = detailData?.journal ?? null;

  const activeAccountIds = React.useMemo(
    () => new Set(activeAccounts.map((acc) => acc.id)),
    [activeAccounts],
  );

  const liveBalance = React.useMemo(
    () => calculateJournalBalance(lines),
    [lines],
  );

  const resetForm = () => {
    setEditingJournal(null);
    setJournalDate(formatDateToYmdJakarta(new Date()));
    setReferenceNumber("");
    setDescription("");
    setLines(createEmptyJournalLines());
    setFormErrors({ headerErrors: {}, lineErrors: {}, hasErrors: false });
    setSubmitError(null);
  };

  const openCreateForm = () => {
    resetForm();
    setIsFormOpen(true);
  };

  const openEditForm = async (journal: JournalEntry) => {
    if (!currentWorkspace || journal.status !== "DRAFT") {
      return;
    }

    setSubmitError(null);
    setFormErrors({ headerErrors: {}, lineErrors: {}, hasErrors: false });
    setIsFormOpen(true);
    setIsLoadingEditJournal(true);

    try {
      const response = await getJournalRequest(currentWorkspace.id, journal.id);
      const fullJournal = response.journal;
      setEditingJournal(fullJournal);
      setJournalDate(fullJournal.journal_date);
      setReferenceNumber(fullJournal.reference_number ?? "");
      setDescription(fullJournal.description);
      setLines(mapJournalToLinesInput(fullJournal));
    } catch (error) {
      if (error instanceof ApiError) {
        if (error.status === 401) {
          await refreshUser();
        }
        toast.error(error.message);
      } else {
        toast.error("Gagal memuat detail draft jurnal untuk diubah.");
      }
      setIsFormOpen(false);
    } finally {
      setIsLoadingEditJournal(false);
    }
  };

  const buildPayload = (): JournalPayload => ({
    journal_date: journalDate,
    description: description.trim(),
    reference_number: referenceNumber.trim() || null,
    lines: lines.map((line) => ({
      account_id: line.account_id,
      description: line.description.trim() || null,
      debit: line.debit || "0",
      credit: line.credit || "0",
    })),
  });

  const handleSaveDraft = async (event: React.FormEvent) => {
    event.preventDefault();
    if (!currentWorkspace || isSavingDraft) {
      return;
    }

    const errors = validateJournalForm(
      {
        journal_date: journalDate,
        description,
        lines,
        activeAccountIds:
          activeAccounts.length > 0 ? activeAccountIds : undefined,
      },
      false,
    );

    setFormErrors(errors);
    setSubmitError(null);

    if (errors.hasErrors) {
      return;
    }

    setIsSavingDraft(true);
    try {
      const payload = buildPayload();
      const response = editingJournal
        ? await updateJournalRequest(
            currentWorkspace.id,
            editingJournal.id,
            payload,
          )
        : await createJournalRequest(currentWorkspace.id, payload);

      toast.success(
        editingJournal
          ? "Draft jurnal berhasil diperbarui."
          : "Draft jurnal berhasil disimpan.",
      );
      setIsFormOpen(false);
      resetForm();
      await refetchList();
      if (detailJournalId === response.journal.id) {
        await refetchDetail();
      }
    } catch (error) {
      if (error instanceof ApiError) {
        if (error.status === 401) {
          await refreshUser();
        }
        setSubmitError(error.message);
      } else {
        setSubmitError("Terjadi kesalahan saat menyimpan draft jurnal.");
      }
    } finally {
      setIsSavingDraft(false);
    }
  };

  const handleRequestPostFromForm = () => {
    const errors = validateJournalForm(
      {
        journal_date: journalDate,
        description,
        lines,
        activeAccountIds:
          activeAccounts.length > 0 ? activeAccountIds : undefined,
      },
      true,
    );

    setFormErrors(errors);
    setSubmitError(null);

    if (errors.hasErrors) {
      return;
    }

    setPostState({
      mode: "FORM",
      journal: editingJournal ?? undefined,
      payload: buildPayload(),
      idempotencyKey: generateIdempotencyKey(),
    });
  };

  const handleRequestPostExisting = (journal: JournalEntry) => {
    setPostState({
      mode: "EXISTING",
      journal,
      idempotencyKey: generateIdempotencyKey(),
    });
  };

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

  return (
    <TransactionPageShell
      title="Jurnal Umum"
      description="Catat dan kelola jurnal akuntansi manual berbasis double-entry secara seimbang."
      breadcrumbLabel="Jurnal Umum"
      parentBreadcrumb={{ label: "Jurnal Umum", href: "/journals" }}
      actions={
        canManage && !isFormOpen ? (
          <Button size="sm" type="button" onClick={openCreateForm}>
            <Plus className="h-4 w-4" />
            <span>Buat Jurnal Baru</span>
          </Button>
        ) : undefined
      }
    >
      {currentWorkspace ? (
        <div className="space-y-6">
          {canManage && isFormOpen ? (
            <Card>
              <CardHeader className="flex flex-row items-start justify-between gap-4 space-y-0">
                <div>
                  <CardTitle className="text-base">
                    {editingJournal
                      ? "Ubah Draft Jurnal Umum"
                      : "Buat Jurnal Umum Baru"}
                  </CardTitle>
                  <CardDescription>
                    Pastikan minimal 2 baris akun aktif terisi serta Total Debit
                    sama dengan Total Kredit sebelum diposting.
                  </CardDescription>
                </div>
                <Button
                  type="button"
                  variant="ghost"
                  size="sm"
                  onClick={() => {
                    setIsFormOpen(false);
                    resetForm();
                  }}
                >
                  <X className="h-4 w-4" />
                  <span className="sr-only">Tutup</span>
                </Button>
              </CardHeader>
              <CardContent>
                {isAccountsLoading || isLoadingEditJournal ? (
                  <div className="space-y-4">
                    <div className="grid gap-4 md:grid-cols-2">
                      <Skeleton className="h-10 w-full" />
                      <Skeleton className="h-10 w-full" />
                    </div>
                    <Skeleton className="h-24 w-full" />
                    <Skeleton className="h-40 w-full" />
                  </div>
                ) : accountsError ? (
                  <Alert variant="destructive">
                    <AlertCircle className="h-4 w-4" />
                    <AlertTitle>Daftar akun COA gagal dimuat</AlertTitle>
                    <AlertDescription>{accountsError}</AlertDescription>
                  </Alert>
                ) : (
                  <form onSubmit={handleSaveDraft} className="space-y-6">
                    {submitError ? (
                      <Alert variant="destructive">
                        <AlertCircle className="h-4 w-4" />
                        <AlertTitle>Gagal memproses jurnal</AlertTitle>
                        <AlertDescription>{submitError}</AlertDescription>
                      </Alert>
                    ) : null}

                    <FormGrid>
                      <FormFieldWrapper
                        id="journal-date"
                        label="Tanggal Jurnal"
                        required
                        error={formErrors.headerErrors.journal_date}
                      >
                        <DatePicker
                          id="journal-date"
                          value={parseYmdToDate(journalDate)}
                          onChange={(date) => {
                            setJournalDate(
                              date ? formatDateToYmdJakarta(date) : "",
                            );
                          }}
                          invalid={Boolean(formErrors.headerErrors.journal_date)}
                          disabled={isSavingDraft}
                        />
                      </FormFieldWrapper>

                      <FormFieldWrapper
                        id="journal-ref"
                        label="Nomor Referensi"
                      >
                        <Input
                          id="journal-ref"
                          value={referenceNumber}
                          onChange={(e) => setReferenceNumber(e.target.value)}
                          placeholder="Contoh: MEMO-2026-01 (opsional)"
                          disabled={isSavingDraft}
                        />
                      </FormFieldWrapper>
                    </FormGrid>

                    <FormFieldWrapper
                      id="journal-desc"
                      label="Keterangan"
                      required
                      error={formErrors.headerErrors.description}
                    >
                      <Textarea
                        id="journal-desc"
                        value={description}
                        onChange={(e) => setDescription(e.target.value)}
                        placeholder="Jelaskan tujuan atau dasar pencatatan jurnal umum ini"
                        rows={2}
                        disabled={isSavingDraft}
                      />
                    </FormFieldWrapper>

                    <div className="space-y-2">
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <span className="text-sm font-medium text-foreground">
                          Baris Jurnal <span className="text-destructive">*</span>
                        </span>
                        {formErrors.headerErrors.lines ? (
                          <span className="text-xs font-medium text-destructive">
                            {formErrors.headerErrors.lines}
                          </span>
                        ) : null}
                      </div>

                      <JournalLinesEditor
                        lines={lines}
                        onChange={(nextLines) => {
                          setLines(nextLines);
                          if (
                            formErrors.headerErrors.lines ||
                            Object.keys(formErrors.lineErrors).length > 0
                          ) {
                            setFormErrors((prev) => ({
                              ...prev,
                              headerErrors: {
                                ...prev.headerErrors,
                                lines: undefined,
                              },
                              lineErrors: {},
                            }));
                          }
                        }}
                        accounts={activeAccounts}
                        lineErrors={formErrors.lineErrors}
                        disabled={isSavingDraft}
                      />
                    </div>

                    <div className="flex flex-wrap items-center justify-end gap-3 border-t border-border pt-4">
                      <Button
                        type="button"
                        variant="outline"
                        disabled={isSavingDraft}
                        onClick={() => {
                          setIsFormOpen(false);
                          resetForm();
                        }}
                      >
                        Batal
                      </Button>

                      <Button
                        type="submit"
                        variant="secondary"
                        disabled={isSavingDraft}
                      >
                        {isSavingDraft ? (
                          <Loader2 className="h-4 w-4 animate-spin" />
                        ) : (
                          <Save className="h-4 w-4" />
                        )}
                        <span>Simpan Draft</span>
                      </Button>

                      <Button
                        type="button"
                        disabled={isSavingDraft}
                        onClick={handleRequestPostFromForm}
                      >
                        <CheckCircle2 className="h-4 w-4" />
                        <span>Posting Jurnal</span>
                      </Button>
                    </div>
                  </form>
                )}
              </CardContent>
            </Card>
          ) : null}

          <Card>
            <CardContent className="pt-6">
              <DataTableShell
                searchValue={searchInput}
                onSearchChange={(val) => setSearchInput(val)}
                searchPlaceholder="Cari keterangan atau nomor referensi jurnal..."
                isLoading={isListLoading}
                loadingRowCount={5}
                loadingColumnCount={7}
                isError={Boolean(listError)}
                errorMessage={listError ?? undefined}
                onRetry={() => void refetchList()}
                isEmpty={!isListLoading && !listError && journals.length === 0}
                emptyTitle="Belum ada jurnal umum"
                emptyDescription={
                  hasActiveFilters
                    ? "Tidak ada jurnal yang cocok dengan filter pencarian Anda."
                    : "Jurnal dari transaksi terposting maupun jurnal manual akan tampil di sini."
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
                  ) : canManage && !isFormOpen ? (
                    <Button type="button" size="sm" onClick={openCreateForm}>
                      <Plus className="h-4 w-4" />
                      <span>Buat Jurnal Baru</span>
                    </Button>
                  ) : undefined
                }
                filterArea={
                  <div className="flex flex-wrap items-center gap-2">
                    <Select
                      value={statusFilter}
                      onValueChange={(value) => {
                        setStatusFilter(value as "ALL" | JournalStatus);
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
                      <TableHead>No. Jurnal</TableHead>
                      <TableHead>
                        <SortableHeader
                          label="Tanggal"
                          direction={sortDirection}
                          onSort={() => {
                            setSortDirection((prev) =>
                              prev === "desc" ? "asc" : "desc",
                            );
                            setPage(1);
                          }}
                        />
                      </TableHead>
                      <TableHead>Keterangan</TableHead>
                      <TableHead className="text-right">Total Debit</TableHead>
                      <TableHead className="text-right">Total Kredit</TableHead>
                      <TableHead>Status</TableHead>
                      <TableHead className="text-right">Aksi</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {journals.map((journal) => (
                      <TableRow key={journal.id}>
                        <TableCell className="whitespace-nowrap">
                          <div className="space-y-1">
                            <span className="font-mono text-xs">
                              {journal.journal_number ?? (
                                <span className="text-muted-foreground">
                                  Draft
                                </span>
                              )}
                            </span>
                            {journal.is_reversal ? (
                              <div>
                                <Badge variant="secondary" className="text-[10px]">
                                  Pembalik
                                </Badge>
                              </div>
                            ) : null}
                          </div>
                        </TableCell>
                        <TableCell className="whitespace-nowrap text-sm">
                          {formatDateId(journal.journal_date)}
                        </TableCell>
                        <TableCell className="max-w-[280px]">
                          <p className="truncate font-medium text-foreground">
                            {journal.description}
                          </p>
                          {journal.reference_number ? (
                            <p className="truncate text-xs text-muted-foreground">
                              Ref: {journal.reference_number}
                            </p>
                          ) : null}
                        </TableCell>
                        <TableCell className="whitespace-nowrap text-right font-medium tabular-nums">
                          {formatIdr(journal.total_debit)}
                        </TableCell>
                        <TableCell className="whitespace-nowrap text-right font-medium tabular-nums">
                          {formatIdr(journal.total_credit)}
                        </TableCell>
                        <TableCell>
                          <TransactionStatusBadge
                            status={journal.status}
                            isReversed={journal.is_reversed}
                          />
                        </TableCell>
                        <TableCell className="whitespace-nowrap text-right">
                          <div className="inline-flex items-center justify-end gap-1">
                            <Button
                              type="button"
                              variant="ghost"
                              size="sm"
                              onClick={() => setDetailJournalId(journal.id)}
                              title="Lihat Detail Jurnal"
                            >
                              <Eye className="h-4 w-4" />
                              <span className="sr-only sm:not-sr-only">
                                Detail
                              </span>
                            </Button>

                            {canManage && journal.status === "DRAFT" ? (
                              <>
                                <Button
                                  type="button"
                                  variant="ghost"
                                  size="sm"
                                  onClick={() => void openEditForm(journal)}
                                  title="Ubah Draft Jurnal"
                                >
                                  <Pencil className="h-4 w-4" />
                                  <span className="sr-only">Ubah</span>
                                </Button>
                                <Button
                                  type="button"
                                  variant="ghost"
                                  size="sm"
                                  onClick={() =>
                                    handleRequestPostExisting(journal)
                                  }
                                  title="Posting Jurnal"
                                >
                                  <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                                  <span className="sr-only">Posting</span>
                                </Button>
                                <Button
                                  type="button"
                                  variant="ghost"
                                  size="sm"
                                  onClick={() => setDeleteTarget(journal)}
                                  title="Hapus Draft Jurnal"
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

          <MasterDataFormDialog
            open={Boolean(detailJournalId)}
            onOpenChange={(open) => {
              if (!open) setDetailJournalId(null);
            }}
            title={
              detailJournal?.journal_number
                ? `Detail Jurnal ${detailJournal.journal_number}`
                : "Detail Jurnal Umum"
            }
            description="Rincian baris debit/kredit beserta status pencatatan akuntansi."
            maxWidthClassName="sm:max-w-3xl max-h-[90vh] overflow-y-auto"
          >
            {isDetailLoading ? (
              <div className="space-y-4 py-2">
                <Skeleton className="h-16 w-full" />
                <Skeleton className="h-40 w-full" />
              </div>
            ) : detailError ? (
              <Alert variant="destructive">
                <AlertCircle className="h-4 w-4" />
                <AlertTitle>Gagal memuat detail jurnal</AlertTitle>
                <AlertDescription>{detailError}</AlertDescription>
              </Alert>
            ) : detailJournal ? (
              <div className="space-y-5">
                {detailJournal.is_reversed ? (
                  <Alert>
                    <AlertTriangle className="h-4 w-4" />
                    <AlertTitle>Jurnal Telah Dibalikkan</AlertTitle>
                    <AlertDescription>
                      Jurnal ini dibalikkan pada{" "}
                      {detailJournal.reversed_at
                        ? formatDateId(detailJournal.reversed_at)
                        : "-"}
                      {detailJournal.reversal_journal?.journal_number
                        ? ` melalui jurnal pembalik ${detailJournal.reversal_journal.journal_number}`
                        : ""}
                      .
                    </AlertDescription>
                  </Alert>
                ) : null}

                {detailJournal.is_reversal && detailJournal.original_journal ? (
                  <Alert>
                    <BookOpen className="h-4 w-4" />
                    <AlertTitle>Jurnal Pembalik</AlertTitle>
                    <AlertDescription>
                      Membalik jurnal asli{" "}
                      {detailJournal.original_journal.journal_number ??
                        detailJournal.original_journal.id}{" "}
                      ({formatDateId(detailJournal.original_journal.journal_date)}
                      ).
                    </AlertDescription>
                  </Alert>
                ) : null}

                <div className="grid gap-3 rounded-lg border border-border bg-muted/30 p-4 text-sm sm:grid-cols-2">
                  <div>
                    <p className="text-xs text-muted-foreground">Status</p>
                    <div className="mt-1">
                      <TransactionStatusBadge
                        status={detailJournal.status}
                        isReversed={detailJournal.is_reversed}
                      />
                    </div>
                  </div>
                  <div>
                    <p className="text-xs text-muted-foreground">
                      Tanggal Jurnal
                    </p>
                    <p className="mt-1 font-medium">
                      {formatDateId(detailJournal.journal_date)}
                    </p>
                  </div>
                  <div>
                    <p className="text-xs text-muted-foreground">
                      Nomor Referensi
                    </p>
                    <p className="mt-1 font-medium">
                      {detailJournal.reference_number ?? "-"}
                    </p>
                  </div>
                  <div>
                    <p className="text-xs text-muted-foreground">
                      Diposting Oleh
                    </p>
                    <p className="mt-1 font-medium">
                      {detailJournal.poster?.name ?? "-"}
                      {detailJournal.posted_at
                        ? ` (${formatDateId(detailJournal.posted_at)})`
                        : ""}
                    </p>
                  </div>
                  <div className="sm:col-span-2">
                    <p className="text-xs text-muted-foreground">Keterangan</p>
                    <p className="mt-1 font-medium">
                      {detailJournal.description}
                    </p>
                  </div>
                </div>

                <div className="overflow-x-auto rounded-lg border border-border">
                  <Table>
                    <TableHeader>
                      <TableRow>
                        <TableHead>Akun COA</TableHead>
                        <TableHead>Keterangan Baris</TableHead>
                        <TableHead className="text-right">Debit</TableHead>
                        <TableHead className="text-right">Kredit</TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      {(detailJournal.lines ?? []).map((line) => (
                        <TableRow key={line.id}>
                          <TableCell className="text-sm font-medium">
                            {line.account
                              ? `${line.account.code} — ${line.account.name}`
                              : line.account_id}
                          </TableCell>
                          <TableCell className="text-sm text-muted-foreground">
                            {line.description ?? "-"}
                          </TableCell>
                          <TableCell className="whitespace-nowrap text-right tabular-nums">
                            {formatIdr(line.debit)}
                          </TableCell>
                          <TableCell className="whitespace-nowrap text-right tabular-nums">
                            {formatIdr(line.credit)}
                          </TableCell>
                        </TableRow>
                      ))}
                      <TableRow className="bg-muted/40 font-semibold">
                        <TableCell colSpan={2}>Total</TableCell>
                        <TableCell className="whitespace-nowrap text-right tabular-nums">
                          {formatIdr(detailJournal.total_debit)}
                        </TableCell>
                        <TableCell className="whitespace-nowrap text-right tabular-nums">
                          {formatIdr(detailJournal.total_credit)}
                        </TableCell>
                      </TableRow>
                    </TableBody>
                  </Table>
                </div>

                {canManage && detailJournal.status === "DRAFT" ? (
                  <div className="flex flex-wrap items-center justify-end gap-2 border-t border-border pt-4">
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => {
                        setDetailJournalId(null);
                        void openEditForm(detailJournal);
                      }}
                    >
                      <Pencil className="h-4 w-4" />
                      <span>Edit Draft</span>
                    </Button>
                    <Button
                      type="button"
                      variant="destructive"
                      size="sm"
                      onClick={() => {
                        setDetailJournalId(null);
                        setDeleteTarget(detailJournal);
                      }}
                    >
                      <Trash2 className="h-4 w-4" />
                      <span>Hapus Draft</span>
                    </Button>
                    <Button
                      type="button"
                      size="sm"
                      onClick={() => {
                        setDetailJournalId(null);
                        handleRequestPostExisting(detailJournal);
                      }}
                    >
                      <CheckCircle2 className="h-4 w-4" />
                      <span>Posting Jurnal</span>
                    </Button>
                  </div>
                ) : null}
              </div>
            ) : null}
          </MasterDataFormDialog>

          <ConfirmDeleteDialog
            open={Boolean(deleteTarget)}
            onOpenChange={(open) => {
              if (!open) setDeleteTarget(null);
            }}
            title="Hapus Draft Jurnal"
            description={`Apakah Anda yakin ingin menghapus draft jurnal "${deleteTarget?.description ?? ""}"?`}
            warningText="Hanya jurnal berstatus Draft yang dapat dihapus. Jurnal yang sudah diposting bersifat permanen."
            onConfirm={async () => {
              if (!deleteTarget) return;
              await deleteJournalRequest(currentWorkspace.id, deleteTarget.id);
              await refetchList();
              return "Draft jurnal berhasil dihapus.";
            }}
          />

          <PostingConfirmationDialog
            open={Boolean(postState)}
            onOpenChange={(open) => {
              if (!open) setPostState(null);
            }}
            title="Konfirmasi Posting Jurnal"
            description="Setelah diposting, jurnal akan memperoleh nomor jurnal resmi, bersifat permanen, dan tidak dapat diubah atau dihapus kembali."
            summaryItems={
              postState?.mode === "FORM"
                ? [
                    { label: "Tanggal", value: formatDateId(journalDate) },
                    {
                      label: "Total Debit",
                      value: formatIdr(liveBalance.totalDebit),
                    },
                    {
                      label: "Total Kredit",
                      value: formatIdr(liveBalance.totalCredit),
                    },
                  ]
                : postState?.journal
                  ? [
                      {
                        label: "Tanggal",
                        value: formatDateId(postState.journal.journal_date),
                      },
                      {
                        label: "Total Debit",
                        value: formatIdr(postState.journal.total_debit),
                      },
                      {
                        label: "Total Kredit",
                        value: formatIdr(postState.journal.total_credit),
                      },
                    ]
                  : []
            }
            onConfirm={async () => {
              if (!postState) return;

              let targetJournalId = postState.journal?.id;

              if (postState.mode === "FORM" && postState.payload) {
                const saved = postState.journal
                  ? await updateJournalRequest(
                      currentWorkspace.id,
                      postState.journal.id,
                      postState.payload,
                    )
                  : await createJournalRequest(
                      currentWorkspace.id,
                      postState.payload,
                    );
                targetJournalId = saved.journal.id;
              }

              if (!targetJournalId) {
                throw new Error("ID jurnal tidak ditemukan untuk diposting.");
              }

              const posted = await postJournalRequest(
                currentWorkspace.id,
                targetJournalId,
                postState.idempotencyKey,
              );

              if (postState.mode === "FORM") {
                setIsFormOpen(false);
                resetForm();
              }

              await refetchList();
              if (detailJournalId === posted.journal.id) {
                await refetchDetail();
              }

              return `Jurnal ${posted.journal.journal_number ?? ""} berhasil diposting.`;
            }}
          />
        </div>
      ) : null}
    </TransactionPageShell>
  );
}

export default function JournalsPage() {
  return (
    <React.Suspense
      fallback={
        <TransactionPageShell
          title="Jurnal Umum"
          description="Memuat jurnal umum..."
          breadcrumbLabel="Jurnal Umum"
          parentBreadcrumb={{ label: "Jurnal Umum", href: "/journals" }}
        >
          <div className="h-48 animate-pulse rounded-lg border border-border bg-muted/40" />
        </TransactionPageShell>
      }
    >
      <JournalsPageContent />
    </React.Suspense>
  );
}
