"use client";

import * as React from "react";
import { AlertCircle, CheckCircle2, Loader2, Save } from "lucide-react";
import { toast } from "sonner";
import { FormFieldWrapper, FormGrid } from "@/components/patterns/form-field";
import { CurrencyInput } from "@/components/patterns/currency-input";
import { useAuth } from "@/components/providers/auth-provider";
import { CashBankAccountSelect } from "@/components/transactions/account-select";
import { CategorySelect } from "@/components/transactions/category-select";
import { PaymentMethodSelect } from "@/components/transactions/payment-method-select";
import { PostingConfirmationDialog } from "@/components/transactions/posting-confirmation-dialog";
import { RelatedPartySelect } from "@/components/transactions/related-party-select";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { DatePicker } from "@/components/ui/date-picker";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { Textarea } from "@/components/ui/textarea";
import { useWorkspaceQuery } from "@/hooks/use-workspace-resource";
import {
  ApiError,
  createExpenseTransactionRequest,
  createIncomeTransactionRequest,
  generateIdempotencyKey,
  listCashBankAccountsRequest,
  listCategoriesRequest,
  listPaymentMethodsRequest,
  listRelatedPartiesRequest,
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
  validateIncomeExpenseForm,
  type IncomeExpenseValidationErrors,
} from "@/lib/transactions";
import type { FinancialTransaction } from "@/types/transaction";

interface IncomeExpenseTransactionFormProps {
  workspaceId: string;
  type: "INCOME" | "EXPENSE";
  initialTransaction?: FinancialTransaction | null;
  onSaved?: (transaction: FinancialTransaction) => Promise<void> | void;
  onCancel?: () => void;
}

export function IncomeExpenseTransactionForm({
  workspaceId,
  type,
  initialTransaction = null,
  onSaved,
  onCancel,
}: IncomeExpenseTransactionFormProps) {
  const { refreshUser } = useAuth();
  const isEdit = Boolean(initialTransaction);

  const [transactionDate, setTransactionDate] = React.useState<string>(
    () =>
      initialTransaction?.transaction_date ??
      formatDateToYmdJakarta(new Date()),
  );
  const [amount, setAmount] = React.useState<string>(
    initialTransaction?.amount ?? "",
  );
  const [categoryId, setCategoryId] = React.useState<string>(
    initialTransaction?.category_id ?? "",
  );
  const [cashBankAccountId, setCashBankAccountId] = React.useState<string>(
    initialTransaction?.cash_bank_account_id ?? "",
  );
  const [paymentMethodId, setPaymentMethodId] = React.useState<string>(
    initialTransaction?.payment_method_id ?? "",
  );
  const [relatedPartyId, setRelatedPartyId] = React.useState<string>(
    initialTransaction?.related_party_id ?? "",
  );
  const [referenceNumber, setReferenceNumber] = React.useState<string>(
    initialTransaction?.reference_number ?? "",
  );
  const [description, setDescription] = React.useState<string>(
    initialTransaction?.description ?? "",
  );

  const [fieldErrors, setFieldErrors] =
    React.useState<IncomeExpenseValidationErrors>({});
  const [formError, setFormError] = React.useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = React.useState(false);

  const [confirmPostOpen, setConfirmPostOpen] = React.useState(false);
  const [pendingPostKey, setPendingPostKey] = React.useState<string>("");
  // Jika draft sudah dibuat sebelum user batal atau gagal posting, simpan ID-nya agar tidak duplikat.
  const [draftIdForPost, setDraftIdForPost] = React.useState<string | null>(
    initialTransaction?.id ?? null,
  );

  React.useEffect(() => {
    setTransactionDate(
      initialTransaction?.transaction_date ??
        formatDateToYmdJakarta(new Date()),
    );
    setAmount(initialTransaction?.amount ?? "");
    setCategoryId(initialTransaction?.category_id ?? "");
    setCashBankAccountId(initialTransaction?.cash_bank_account_id ?? "");
    setPaymentMethodId(initialTransaction?.payment_method_id ?? "");
    setRelatedPartyId(initialTransaction?.related_party_id ?? "");
    setReferenceNumber(initialTransaction?.reference_number ?? "");
    setDescription(initialTransaction?.description ?? "");
    setDraftIdForPost(initialTransaction?.id ?? null);
    setFieldErrors({});
    setFormError(null);
  }, [initialTransaction, workspaceId, type]);

  const fetchCategories = React.useCallback(
    (wsId: string, signal: AbortSignal) =>
      listCategoriesRequest(
        wsId,
        { type, is_active: true, per_page: 100 },
        signal,
      ),
    [type],
  );
  const fetchCashBanks = React.useCallback(
    (wsId: string, signal: AbortSignal) =>
      listCashBankAccountsRequest(wsId, { is_active: true, per_page: 100 }, signal),
    [],
  );
  const fetchPaymentMethods = React.useCallback(
    (wsId: string, signal: AbortSignal) =>
      listPaymentMethodsRequest(wsId, { is_active: true, per_page: 100 }, signal),
    [],
  );
  const fetchRelatedParties = React.useCallback(
    (wsId: string, signal: AbortSignal) =>
      listRelatedPartiesRequest(wsId, { is_active: true, per_page: 100 }, signal),
    [],
  );

  const {
    data: categoriesData,
    isLoading: loadingCategories,
    error: categoriesError,
    refetch: refetchCategories,
  } = useWorkspaceQuery({
    fetcher: fetchCategories,
    defaultErrorMessage: "Gagal memuat daftar kategori.",
  });

  const {
    data: cashBankData,
    isLoading: loadingCashBank,
    error: cashBankError,
    refetch: refetchCashBank,
  } = useWorkspaceQuery({
    fetcher: fetchCashBanks,
    defaultErrorMessage: "Gagal memuat daftar akun Kas & Bank.",
  });

  const {
    data: paymentMethodData,
    isLoading: loadingPaymentMethod,
    error: paymentMethodError,
    refetch: refetchPaymentMethod,
  } = useWorkspaceQuery({
    fetcher: fetchPaymentMethods,
    defaultErrorMessage: "Gagal memuat metode pembayaran.",
  });

  const {
    data: relatedPartyData,
    isLoading: loadingParties,
    error: partyError,
    refetch: refetchParties,
  } = useWorkspaceQuery({
    fetcher: fetchRelatedParties,
    defaultErrorMessage: "Gagal memuat pihak terkait.",
  });

  const isMasterLoading =
    loadingCategories ||
    loadingCashBank ||
    loadingPaymentMethod ||
    loadingParties;

  const masterError =
    categoriesError || cashBankError || paymentMethodError || partyError;

  const categories = categoriesData?.categories ?? [];
  const cashBankAccounts = cashBankData?.cash_bank_accounts ?? [];
  const paymentMethods = paymentMethodData?.payment_methods ?? [];
  const relatedParties = relatedPartyData?.parties ?? [];

  const buildPayload = () => ({
    transaction_date: transactionDate,
    amount,
    category_id: categoryId,
    cash_bank_account_id: cashBankAccountId,
    payment_method_id: paymentMethodId,
    related_party_id: relatedPartyId.trim() === "" ? null : relatedPartyId,
    reference_number: referenceNumber.trim() === "" ? null : referenceNumber.trim(),
    description: description.trim() === "" ? null : description.trim(),
  });

  const runValidation = (): boolean => {
    const errors = validateIncomeExpenseForm(
      {
        transaction_date: transactionDate,
        amount,
        category_id: categoryId,
        cash_bank_account_id: cashBankAccountId,
        payment_method_id: paymentMethodId,
        related_party_id: relatedPartyId,
        description,
        reference_number: referenceNumber,
      },
      type,
    );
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
        category_id: error.errors.category_id?.[0],
        cash_bank_account_id: error.errors.cash_bank_account_id?.[0],
        payment_method_id: error.errors.payment_method_id?.[0],
        related_party_id: error.errors.related_party_id?.[0],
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

    const res =
      type === "INCOME"
        ? await createIncomeTransactionRequest(workspaceId, payload)
        : await createExpenseTransactionRequest(workspaceId, payload);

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
          ? "Draft transaksi berhasil diperbarui."
          : "Draft transaksi berhasil disimpan.",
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
      return postRes.message ?? "Transaksi berhasil disimpan dan diposting.";
    } catch (error) {
      await applyApiErrors(error);
      throw error;
    } finally {
      setIsSubmitting(false);
    }
  };

  const selectedCategory = categories.find((c) => c.id === categoryId);
  const selectedCashBank = cashBankAccounts.find(
    (a) => a.id === cashBankAccountId,
  );

  return (
    <Card>
      <CardHeader>
        <CardTitle>
          {isEdit
            ? type === "INCOME"
              ? "Ubah Draft Pemasukan"
              : "Ubah Draft Pengeluaran"
            : type === "INCOME"
              ? "Catat Pemasukan Baru"
              : "Catat Pengeluaran Baru"}
        </CardTitle>
        <CardDescription>
          {type === "INCOME"
            ? "Simpan sebagai draft atau langsung posting untuk membentuk jurnal Debit Kas/Bank dan Kredit Pendapatan."
            : "Simpan sebagai draft atau langsung posting untuk membentuk jurnal Debit Beban dan Kredit Kas/Bank."}
        </CardDescription>
      </CardHeader>
      <CardContent>
        {isMasterLoading ? (
          <div className="space-y-4">
            <Skeleton className="h-10 w-full" />
            <Skeleton className="h-10 w-full" />
            <Skeleton className="h-24 w-full" />
          </div>
        ) : masterError ? (
          <Alert variant="destructive">
            <AlertCircle className="h-4 w-4" />
            <AlertTitle>Gagal memuat data referensi</AlertTitle>
            <AlertDescription className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
              <span>{masterError}</span>
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => {
                  void refetchCategories();
                  void refetchCashBank();
                  void refetchPaymentMethod();
                  void refetchParties();
                }}
              >
                Coba Lagi
              </Button>
            </AlertDescription>
          </Alert>
        ) : (
          <form onSubmit={handleSaveDraft} className="space-y-5" noValidate>
            {formError ? (
              <Alert variant="destructive">
                <AlertCircle className="h-4 w-4" />
                <AlertTitle>Gagal menyimpan transaksi</AlertTitle>
                <AlertDescription>{formError}</AlertDescription>
              </Alert>
            ) : null}

            <FormGrid>
              <FormFieldWrapper
                id="tx-date"
                label="Tanggal Transaksi"
                required
                error={fieldErrors.transaction_date}
              >
                <DatePicker
                  id="tx-date"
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
                id="tx-amount"
                label="Jumlah"
                required
                error={fieldErrors.amount}
              >
                <CurrencyInput
                  id="tx-amount"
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
                id="tx-category"
                label={
                  type === "INCOME"
                    ? "Kategori Pemasukan"
                    : "Kategori Pengeluaran"
                }
                required
                hint={
                  selectedCategory && !selectedCategory.linked_coa_id
                    ? "Perhatian: Kategori ini belum ditautkan ke akun COA."
                    : undefined
                }
                error={fieldErrors.category_id}
              >
                <CategorySelect
                  id="tx-category"
                  value={categoryId}
                  onValueChange={(nextId) => {
                    setCategoryId(nextId);
                    if (fieldErrors.category_id) {
                      setFieldErrors((prev) => ({
                        ...prev,
                        category_id: undefined,
                      }));
                    }
                  }}
                  categories={categories}
                  placeholder={
                    type === "INCOME"
                      ? "Pilih kategori pemasukan"
                      : "Pilih kategori pengeluaran"
                  }
                  emptyLabel={
                    type === "INCOME"
                      ? "Belum ada kategori pemasukan aktif"
                      : "Belum ada kategori pengeluaran aktif"
                  }
                  disabled={isSubmitting}
                  invalid={Boolean(fieldErrors.category_id)}
                />
              </FormFieldWrapper>

              <FormFieldWrapper
                id="tx-cash-bank"
                label={
                  type === "INCOME" ? "Masuk ke Kas/Bank" : "Sumber Kas/Bank"
                }
                required
                error={fieldErrors.cash_bank_account_id}
              >
                <CashBankAccountSelect
                  id="tx-cash-bank"
                  value={cashBankAccountId}
                  onValueChange={(nextId) => {
                    setCashBankAccountId(nextId);
                    if (fieldErrors.cash_bank_account_id) {
                      setFieldErrors((prev) => ({
                        ...prev,
                        cash_bank_account_id: undefined,
                      }));
                    }
                  }}
                  accounts={cashBankAccounts}
                  placeholder="Pilih akun Kas & Bank"
                  disabled={isSubmitting}
                  invalid={Boolean(fieldErrors.cash_bank_account_id)}
                />
              </FormFieldWrapper>
            </FormGrid>

            <FormGrid>
              <FormFieldWrapper
                id="tx-payment-method"
                label="Metode Pembayaran"
                required
                error={fieldErrors.payment_method_id}
              >
                <PaymentMethodSelect
                  id="tx-payment-method"
                  value={paymentMethodId}
                  onValueChange={(nextId) => {
                    setPaymentMethodId(nextId);
                    if (fieldErrors.payment_method_id) {
                      setFieldErrors((prev) => ({
                        ...prev,
                        payment_method_id: undefined,
                      }));
                    }
                  }}
                  paymentMethods={paymentMethods}
                  disabled={isSubmitting}
                  invalid={Boolean(fieldErrors.payment_method_id)}
                />
              </FormFieldWrapper>

              <FormFieldWrapper
                id="tx-related-party"
                label="Pihak Terkait"
                hint="Opsional."
                error={fieldErrors.related_party_id}
              >
                <RelatedPartySelect
                  id="tx-related-party"
                  value={relatedPartyId}
                  onValueChange={setRelatedPartyId}
                  parties={relatedParties}
                  disabled={isSubmitting}
                  invalid={Boolean(fieldErrors.related_party_id)}
                />
              </FormFieldWrapper>
            </FormGrid>

            <FormFieldWrapper
              id="tx-reference"
              label="Nomor Referensi"
              hint="Opsional (misalnya nomor kuitansi atau bukti transfer)."
              error={fieldErrors.reference_number}
            >
              <Input
                id="tx-reference"
                type="text"
                placeholder="Contoh: INV-2026-001"
                value={referenceNumber}
                onChange={(e) => setReferenceNumber(e.target.value)}
                invalid={Boolean(fieldErrors.reference_number)}
                disabled={isSubmitting}
              />
            </FormFieldWrapper>

            <FormFieldWrapper
              id="tx-description"
              label="Keterangan"
              hint="Opsional."
              error={fieldErrors.description}
            >
              <Textarea
                id="tx-description"
                rows={3}
                placeholder="Catatan singkat transaksi"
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
          title={
            type === "INCOME"
              ? "Konfirmasi Posting Pemasukan"
              : "Konfirmasi Posting Pengeluaran"
          }
          description="Transaksi akan disimpan dan langsung diposting ke jurnal akuntansi."
          summaryItems={[
            { label: "Tanggal", value: formatDateId(transactionDate) },
            { label: "Jumlah", value: formatIdr(amount || "0") },
            { label: "Kategori", value: selectedCategory?.name ?? "-" },
            { label: "Akun Kas/Bank", value: selectedCashBank?.name ?? "-" },
          ]}
          confirmLabel="Simpan dan Posting"
          onConfirm={handleConfirmSaveAndPost}
        />
      </CardContent>
    </Card>
  );
}
