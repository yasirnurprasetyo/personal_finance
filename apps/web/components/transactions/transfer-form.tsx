"use client";

import * as React from "react";
import { AlertCircle, CheckCircle2, Info, Loader2, Save } from "lucide-react";
import { toast } from "sonner";
import { CurrencyInput } from "@/components/patterns/currency-input";
import { FormFieldWrapper, FormGrid } from "@/components/patterns/form-field";
import { useAuth } from "@/components/providers/auth-provider";
import { CashBankAccountSelect } from "@/components/transactions/account-select";
import { PostingConfirmationDialog } from "@/components/transactions/posting-confirmation-dialog";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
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
import { Skeleton } from "@/components/ui/skeleton";
import { Textarea } from "@/components/ui/textarea";
import { useWorkspaceQuery } from "@/hooks/use-workspace-resource";
import {
  ApiError,
  createTransferTransactionRequest,
  generateIdempotencyKey,
  listCashBankAccountsRequest,
  postTransactionRequest,
  updateTransactionRequest,
} from "@/lib/api-client";
import {
  formatDateId,
  formatDateToYmdJakarta,
  formatIdr,
  parseYmdToDate,
} from "@/lib/format";
import {
  validateTransferForm,
  type TransferValidationErrors,
} from "@/lib/transactions";
import type { FinancialTransaction } from "@/types/transaction";

interface TransferTransactionFormProps {
  workspaceId: string;
  initialTransaction?: FinancialTransaction | null;
  onSaved?: (transaction: FinancialTransaction) => Promise<void> | void;
  onCancel?: () => void;
}

export function TransferTransactionForm({
  workspaceId,
  initialTransaction = null,
  onSaved,
  onCancel,
}: TransferTransactionFormProps) {
  const { refreshUser } = useAuth();
  const isEdit = Boolean(initialTransaction);

  const [transactionDate, setTransactionDate] = React.useState<string>(
    () =>
      initialTransaction?.transaction_date ??
      formatDateToYmdJakarta(new Date()),
  );
  const [sourceAccountId, setSourceAccountId] = React.useState<string>(
    initialTransaction?.source_account_id ?? "",
  );
  const [destinationAccountId, setDestinationAccountId] =
    React.useState<string>(initialTransaction?.destination_account_id ?? "");
  const [amount, setAmount] = React.useState<string>(
    initialTransaction?.amount ?? "",
  );
  const [referenceNumber, setReferenceNumber] = React.useState<string>(
    initialTransaction?.reference_number ?? "",
  );
  const [description, setDescription] = React.useState<string>(
    initialTransaction?.description ?? "",
  );

  const [fieldErrors, setFieldErrors] =
    React.useState<TransferValidationErrors>({});
  const [formError, setFormError] = React.useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = React.useState(false);

  const [confirmPostOpen, setConfirmPostOpen] = React.useState(false);
  const [pendingPostKey, setPendingPostKey] = React.useState<string>("");
  const [draftIdForPost, setDraftIdForPost] = React.useState<string | null>(
    initialTransaction?.id ?? null,
  );

  React.useEffect(() => {
    setTransactionDate(
      initialTransaction?.transaction_date ??
        formatDateToYmdJakarta(new Date()),
    );
    setSourceAccountId(initialTransaction?.source_account_id ?? "");
    setDestinationAccountId(initialTransaction?.destination_account_id ?? "");
    setAmount(initialTransaction?.amount ?? "");
    setReferenceNumber(initialTransaction?.reference_number ?? "");
    setDescription(initialTransaction?.description ?? "");
    setDraftIdForPost(initialTransaction?.id ?? null);
    setFieldErrors({});
    setFormError(null);
  }, [initialTransaction, workspaceId]);

  const fetchCashBanks = React.useCallback(
    (wsId: string, signal: AbortSignal) =>
      listCashBankAccountsRequest(wsId, { is_active: true, per_page: 100 }, signal),
    [],
  );

  const {
    data: cashBankData,
    isLoading: loadingCashBank,
    error: cashBankError,
    refetch: refetchCashBank,
  } = useWorkspaceQuery({
    fetcher: fetchCashBanks,
    defaultErrorMessage: "Gagal memuat daftar akun Kas & Bank.",
  });

  const cashBankAccounts = cashBankData?.cash_bank_accounts ?? [];

  const buildPayload = () => ({
    transaction_date: transactionDate,
    amount,
    source_account_id: sourceAccountId,
    destination_account_id: destinationAccountId,
    reference_number: referenceNumber.trim() === "" ? null : referenceNumber.trim(),
    description: description.trim() === "" ? null : description.trim(),
  });

  const runValidation = (): boolean => {
    const errors = validateTransferForm({
      transaction_date: transactionDate,
      amount,
      source_account_id: sourceAccountId,
      destination_account_id: destinationAccountId,
      description,
      reference_number: referenceNumber,
    });
    setFieldErrors(errors);
    return Object.keys(errors).length === 0;
  };

  const applyApiErrors = async (error: unknown) => {
    if (error instanceof ApiError) {
      if (error.status === 401) {
        await refreshUser();
      }
      setFieldErrors({
        transaction_date: error.errors.transaction_date?.[0],
        amount: error.errors.amount?.[0],
        source_account_id: error.errors.source_account_id?.[0],
        destination_account_id: error.errors.destination_account_id?.[0],
        reference_number: error.errors.reference_number?.[0],
        description: error.errors.description?.[0],
      });
      setFormError(error.message);
      toast.error(error.message);
    } else {
      const msg = "Tidak dapat terhubung ke server. Silakan coba kembali.";
      setFormError(msg);
      toast.error(msg);
    }
  };

  const saveDraft = async (): Promise<FinancialTransaction> => {
    const payload = buildPayload();
    if (draftIdForPost) {
      const res = await updateTransactionRequest(
        workspaceId,
        draftIdForPost,
        payload,
      );
      return res.transaction;
    }

    const res = await createTransferTransactionRequest(workspaceId, payload);
    setDraftIdForPost(res.transaction.id);
    return res.transaction;
  };

  const handleSaveDraft = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (isSubmitting) {
      return;
    }

    setFormError(null);
    if (!runValidation()) {
      return;
    }

    setIsSubmitting(true);
    try {
      const saved = await saveDraft();
      toast.success(
        isEdit
          ? "Draft transfer berhasil diperbarui."
          : "Draft transfer berhasil disimpan.",
      );
      if (!isEdit) {
        setDraftIdForPost(null);
        setAmount("");
        setReferenceNumber("");
        setDescription("");
      }
      await onSaved?.(saved);
    } catch (error) {
      await applyApiErrors(error);
    } finally {
      setIsSubmitting(false);
    }
  };

  const handleOpenPostConfirm = () => {
    if (isSubmitting) {
      return;
    }

    setFormError(null);
    if (!runValidation()) {
      return;
    }

    setPendingPostKey(generateIdempotencyKey());
    setConfirmPostOpen(true);
  };

  const handleConfirmSaveAndPost = async (): Promise<string> => {
    setIsSubmitting(true);
    try {
      const savedDraft = await saveDraft();
      const postRes = await postTransactionRequest(
        workspaceId,
        savedDraft.id,
        pendingPostKey,
      );

      if (!isEdit) {
        setDraftIdForPost(null);
        setAmount("");
        setReferenceNumber("");
        setDescription("");
      }
      await onSaved?.(postRes.transaction);
      return postRes.message ?? "Transfer berhasil disimpan dan diposting.";
    } catch (error) {
      await applyApiErrors(error);
      throw error;
    } finally {
      setIsSubmitting(false);
    }
  };

  const sourceAccount = cashBankAccounts.find((a) => a.id === sourceAccountId);
  const destinationAccount = cashBankAccounts.find(
    (a) => a.id === destinationAccountId,
  );

  return (
    <Card>
      <CardHeader>
        <CardTitle>
          {isEdit ? "Ubah Draft Transfer" : "Catat Transfer Antar Akun"}
        </CardTitle>
        <CardDescription>
          Pemindahan dana antar akun Kas & Bank milik workspace sendiri tanpa
          memengaruhi pemasukan, pengeluaran, maupun total aset.
        </CardDescription>
      </CardHeader>
      <CardContent>
        {loadingCashBank ? (
          <div className="space-y-4">
            <Skeleton className="h-10 w-full" />
            <Skeleton className="h-10 w-full" />
            <Skeleton className="h-24 w-full" />
          </div>
        ) : cashBankError ? (
          <Alert variant="destructive">
            <AlertCircle className="h-4 w-4" />
            <AlertTitle>Gagal memuat akun Kas & Bank</AlertTitle>
            <AlertDescription className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
              <span>{cashBankError}</span>
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => void refetchCashBank()}
              >
                Coba Lagi
              </Button>
            </AlertDescription>
          </Alert>
        ) : (
          <form onSubmit={handleSaveDraft} className="space-y-5" noValidate>
            <Alert>
              <Info className="h-4 w-4" />
              <AlertTitle>Perpindahan Aset Internal</AlertTitle>
              <AlertDescription>
                Transfer tidak menggunakan kategori pemasukan maupun pengeluaran
                dan membentuk jurnal Debit Akun Tujuan / Kredit Akun Asal.
              </AlertDescription>
            </Alert>

            {formError ? (
              <Alert variant="destructive">
                <AlertCircle className="h-4 w-4" />
                <AlertTitle>Gagal menyimpan transfer</AlertTitle>
                <AlertDescription>{formError}</AlertDescription>
              </Alert>
            ) : null}

            <FormGrid>
              <FormFieldWrapper
                id="trf-date"
                label="Tanggal Transfer"
                required
                error={fieldErrors.transaction_date}
              >
                <DatePicker
                  id="trf-date"
                  value={parseYmdToDate(transactionDate)}
                  onChange={(date) => {
                    if (date) {
                      setTransactionDate(formatDateToYmdJakarta(date));
                    }
                    if (fieldErrors.transaction_date) {
                      setFieldErrors((prev) => ({
                        ...prev,
                        transaction_date: undefined,
                      }));
                    }
                  }}
                  invalid={Boolean(fieldErrors.transaction_date)}
                  disabled={isSubmitting}
                />
              </FormFieldWrapper>

              <FormFieldWrapper
                id="trf-amount"
                label="Jumlah Transfer"
                required
                error={fieldErrors.amount}
              >
                <CurrencyInput
                  id="trf-amount"
                  value={amount}
                  onValueChange={(nextValue) => {
                    setAmount(nextValue);
                    if (fieldErrors.amount) {
                      setFieldErrors((prev) => ({ ...prev, amount: undefined }));
                    }
                  }}
                  invalid={Boolean(fieldErrors.amount)}
                  disabled={isSubmitting}
                />
              </FormFieldWrapper>
            </FormGrid>

            <FormGrid>
              <FormFieldWrapper
                id="trf-source"
                label="Dari Akun"
                required
                error={fieldErrors.source_account_id}
              >
                <CashBankAccountSelect
                  id="trf-source"
                  value={sourceAccountId}
                  onValueChange={(nextId) => {
                    setSourceAccountId(nextId);
                    if (destinationAccountId === nextId) {
                      setDestinationAccountId("");
                    }
                    if (fieldErrors.source_account_id) {
                      setFieldErrors((prev) => ({
                        ...prev,
                        source_account_id: undefined,
                      }));
                    }
                  }}
                  accounts={cashBankAccounts}
                  placeholder="Pilih akun asal"
                  disabled={isSubmitting}
                  invalid={Boolean(fieldErrors.source_account_id)}
                />
              </FormFieldWrapper>

              <FormFieldWrapper
                id="trf-destination"
                label="Ke Akun"
                required
                error={fieldErrors.destination_account_id}
              >
                <CashBankAccountSelect
                  id="trf-destination"
                  value={destinationAccountId}
                  onValueChange={(nextId) => {
                    setDestinationAccountId(nextId);
                    if (fieldErrors.destination_account_id) {
                      setFieldErrors((prev) => ({
                        ...prev,
                        destination_account_id: undefined,
                      }));
                    }
                  }}
                  accounts={cashBankAccounts}
                  excludeId={sourceAccountId || undefined}
                  placeholder="Pilih akun tujuan"
                  disabled={isSubmitting}
                  invalid={Boolean(fieldErrors.destination_account_id)}
                />
              </FormFieldWrapper>
            </FormGrid>

            <FormFieldWrapper
              id="trf-reference"
              label="Nomor Referensi"
              hint="Opsional."
              error={fieldErrors.reference_number}
            >
              <Input
                id="trf-reference"
                type="text"
                placeholder="Contoh: TRF-2026-001"
                value={referenceNumber}
                onChange={(e) => setReferenceNumber(e.target.value)}
                invalid={Boolean(fieldErrors.reference_number)}
                disabled={isSubmitting}
              />
            </FormFieldWrapper>

            <FormFieldWrapper
              id="trf-description"
              label="Keterangan"
              hint="Opsional."
              error={fieldErrors.description}
            >
              <Textarea
                id="trf-description"
                rows={3}
                placeholder="Catatan singkat pemindahan dana"
                value={description}
                onChange={(e) => setDescription(e.target.value)}
                invalid={Boolean(fieldErrors.description)}
                disabled={isSubmitting}
              />
            </FormFieldWrapper>

            <div className="flex flex-wrap items-center justify-end gap-2 border-t border-border pt-4">
              {onCancel ? (
                <Button
                  type="button"
                  variant="outline"
                  onClick={onCancel}
                  disabled={isSubmitting}
                >
                  Batal
                </Button>
              ) : null}
              <Button
                type="submit"
                variant="outline"
                disabled={isSubmitting}
              >
                {isSubmitting ? (
                  <Loader2 className="h-4 w-4 animate-spin" />
                ) : (
                  <Save className="h-4 w-4" />
                )}
                <span>Simpan Draft</span>
              </Button>
              <Button
                type="button"
                disabled={isSubmitting}
                onClick={handleOpenPostConfirm}
              >
                <CheckCircle2 className="h-4 w-4" />
                <span>Simpan dan Posting</span>
              </Button>
            </div>
          </form>
        )}

        <PostingConfirmationDialog
          open={confirmPostOpen}
          onOpenChange={setConfirmPostOpen}
          title="Konfirmasi Posting Transfer"
          description="Transfer dana akan disimpan dan langsung diposting ke jurnal akuntansi."
          summaryItems={[
            { label: "Tanggal", value: formatDateId(transactionDate) },
            { label: "Jumlah", value: formatIdr(amount || "0") },
            { label: "Dari Akun", value: sourceAccount?.name ?? "-" },
            { label: "Ke Akun", value: destinationAccount?.name ?? "-" },
          ]}
          confirmLabel="Simpan dan Posting"
          onConfirm={handleConfirmSaveAndPost}
        />
      </CardContent>
    </Card>
  );
}
