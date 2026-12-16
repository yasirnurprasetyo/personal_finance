"use client";

import * as React from "react";
import { AlertCircle, Info, Loader2, Plus, Save } from "lucide-react";
import { toast } from "sonner";
import { MasterDataFormDialog } from "@/components/master-data/master-data-form-dialog";
import { StatusBadge } from "@/components/master-data/status-badge";
import { FormFieldWrapper } from "@/components/patterns/form-field";
import { useAuth } from "@/components/providers/auth-provider";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { DialogFooter } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Skeleton } from "@/components/ui/skeleton";
import { Switch } from "@/components/ui/switch";
import { Textarea } from "@/components/ui/textarea";
import {
  ApiError,
  createCashBankAccountRequest,
  getCashBankAccountRequest,
  updateCashBankAccountRequest,
} from "@/lib/api-client";
import { formatDateId } from "@/lib/format";
import {
  CASH_BANK_TYPE_LABELS,
  CASH_BANK_TYPE_OPTIONS,
} from "@/lib/master-data";
import type {
  Account,
  CashBankAccount,
  CashBankAccountType,
  CashBankPayload,
} from "@/types/master-data";

interface CashBankFormErrors {
  name?: string;
  account_type?: string;
  linked_coa_id?: string;
  institution_name?: string;
  account_number?: string;
  description?: string;
}

interface CashBankFormDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  workspaceId: string;
  mode: "create" | "edit";
  cashBank: CashBankAccount | null;
  assetCoaAccounts: Account[];
  onSuccess: () => Promise<void>;
}

export function CashBankFormDialog({
  open,
  onOpenChange,
  workspaceId,
  mode,
  cashBank,
  assetCoaAccounts,
  onSuccess,
}: CashBankFormDialogProps) {
  const { refreshUser } = useAuth();

  const [name, setName] = React.useState("");
  const [accountType, setAccountType] =
    React.useState<CashBankAccountType>("BANK");
  const [institutionName, setInstitutionName] = React.useState("");
  const [accountNumber, setAccountNumber] = React.useState("");
  const [clearAccountNumber, setClearAccountNumber] = React.useState(false);
  const [linkedCoaId, setLinkedCoaId] = React.useState("");
  const [description, setDescription] = React.useState("");
  const [isActive, setIsActive] = React.useState(true);

  const [isSubmitting, setIsSubmitting] = React.useState(false);
  const [fieldErrors, setFieldErrors] = React.useState<CashBankFormErrors>(
    {},
  );
  const [formError, setFormError] = React.useState<string | null>(null);

  React.useEffect(() => {
    if (!open) {
      return;
    }

    if (mode === "edit" && cashBank) {
      setName(cashBank.name);
      setAccountType(cashBank.account_type);
      setInstitutionName(cashBank.institution_name ?? "");
      // Jangan pernah mengisi ulang input dengan nilai masking dari server.
      setAccountNumber("");
      setClearAccountNumber(false);
      setLinkedCoaId(cashBank.linked_coa_id);
      setDescription(cashBank.description ?? "");
      setIsActive(cashBank.is_active);
    } else {
      setName("");
      setAccountType("BANK");
      setInstitutionName("");
      setAccountNumber("");
      setClearAccountNumber(false);
      setLinkedCoaId("");
      setDescription("");
      setIsActive(true);
    }
    setFieldErrors({});
    setFormError(null);
  }, [open, mode, cashBank]);

  const validateClient = (): boolean => {
    const errors: CashBankFormErrors = {};
    if (!name.trim()) {
      errors.name = "Nama akun Kas & Bank wajib diisi.";
    }
    if (!linkedCoaId) {
      errors.linked_coa_id = "Akun COA bertipe Aset wajib dipilih.";
    }
    setFieldErrors(errors);
    return Object.keys(errors).length === 0;
  };

  const handleSubmit = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setFormError(null);

    if (!validateClient()) {
      return;
    }

    setIsSubmitting(true);
    try {
      const payload: CashBankPayload = {
        name: name.trim(),
        account_type: accountType,
        linked_coa_id: linkedCoaId,
        institution_name:
          institutionName.trim() === "" ? null : institutionName.trim(),
        description: description.trim() === "" ? null : description.trim(),
        is_active: isActive,
      };

      if (mode === "create") {
        payload.account_number =
          accountNumber.trim() === "" ? null : accountNumber.trim();
      } else if (clearAccountNumber) {
        payload.account_number = null;
      } else if (accountNumber.trim() !== "") {
        payload.account_number = accountNumber.trim();
      }

      const response =
        mode === "edit" && cashBank
          ? await updateCashBankAccountRequest(
              workspaceId,
              cashBank.id,
              payload,
            )
          : await createCashBankAccountRequest(workspaceId, payload);

      toast.success(
        response.message ??
          (mode === "edit"
            ? "Akun Kas & Bank berhasil diperbarui."
            : "Akun Kas & Bank berhasil dibuat."),
      );
      await onSuccess();
      onOpenChange(false);
    } catch (error) {
      if (error instanceof ApiError) {
        if (error.status === 401) {
          await refreshUser();
        }
        setFieldErrors({
          name: error.errors.name?.[0],
          account_type: error.errors.account_type?.[0],
          linked_coa_id: error.errors.linked_coa_id?.[0],
          institution_name: error.errors.institution_name?.[0],
          account_number: error.errors.account_number?.[0],
          description: error.errors.description?.[0],
        });
        setFormError(error.message);
      } else {
        setFormError("Tidak dapat terhubung ke server. Silakan coba kembali.");
      }
    } finally {
      setIsSubmitting(false);
    }
  };

  return (
    <MasterDataFormDialog
      open={open}
      onOpenChange={(nextOpen) => {
        if (!isSubmitting) {
          onOpenChange(nextOpen);
        }
      }}
      title={
        mode === "edit" ? "Ubah Akun Kas & Bank" : "Tambah Akun Kas & Bank"
      }
      description="Hubungkan akun kas, bank, atau e-wallet ke akun COA bertipe Aset."
    >
      <form onSubmit={handleSubmit} className="space-y-4" noValidate>
        {formError ? (
          <Alert variant="destructive">
            <AlertCircle className="h-4 w-4" />
            <AlertTitle>Gagal menyimpan akun Kas & Bank</AlertTitle>
            <AlertDescription>{formError}</AlertDescription>
          </Alert>
        ) : null}

        <Alert>
          <Info className="h-4 w-4" />
          <AlertTitle>Catatan Saldo Akun</AlertTitle>
          <AlertDescription>
            Saldo Kas & Bank tidak dapat diisi manual dan akan dihitung otomatis
            dari jurnal akuntansi yang telah diposting pada phase mendatang.
          </AlertDescription>
        </Alert>

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FormFieldWrapper
            id="cb-name"
            label="Nama Akun"
            required
            error={fieldErrors.name}
          >
            <Input
              id="cb-name"
              type="text"
              placeholder="Contoh: BCA Operasional"
              value={name}
              onChange={(e) => {
                setName(e.target.value);
                if (fieldErrors.name) {
                  setFieldErrors((prev) => ({ ...prev, name: undefined }));
                }
              }}
              invalid={Boolean(fieldErrors.name)}
              disabled={isSubmitting}
              required
            />
          </FormFieldWrapper>

          <FormFieldWrapper
            id="cb-type"
            label="Jenis Akun"
            required
            error={fieldErrors.account_type}
          >
            <Select
              value={accountType}
              onValueChange={(value) => {
                setAccountType(value as CashBankAccountType);
                if (fieldErrors.account_type) {
                  setFieldErrors((prev) => ({
                    ...prev,
                    account_type: undefined,
                  }));
                }
              }}
              disabled={isSubmitting}
            >
              <SelectTrigger
                id="cb-type"
                invalid={Boolean(fieldErrors.account_type)}
              >
                <SelectValue placeholder="Pilih jenis akun" />
              </SelectTrigger>
              <SelectContent>
                {CASH_BANK_TYPE_OPTIONS.map((option) => (
                  <SelectItem key={option.value} value={option.value}>
                    {option.label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </FormFieldWrapper>
        </div>

        <FormFieldWrapper
          id="cb-coa"
          label="Akun COA"
          required
          hint="Hanya akun COA bertipe Aset (ASSET) yang kompatibel."
          error={fieldErrors.linked_coa_id}
        >
          <Select
            value={linkedCoaId}
            onValueChange={(value) => {
              setLinkedCoaId(value);
              if (fieldErrors.linked_coa_id) {
                setFieldErrors((prev) => ({
                  ...prev,
                  linked_coa_id: undefined,
                }));
              }
            }}
            disabled={isSubmitting}
          >
            <SelectTrigger
              id="cb-coa"
              invalid={Boolean(fieldErrors.linked_coa_id)}
            >
              <SelectValue placeholder="Pilih akun COA Aset" />
            </SelectTrigger>
            <SelectContent>
              {assetCoaAccounts.length === 0 ? (
                <SelectItem value="__EMPTY__" disabled>
                  Belum ada akun COA bertipe Aset
                </SelectItem>
              ) : (
                assetCoaAccounts.map((account) => (
                  <SelectItem key={account.id} value={account.id}>
                    {account.code} — {account.name}
                  </SelectItem>
                ))
              )}
            </SelectContent>
          </Select>
        </FormFieldWrapper>

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FormFieldWrapper
            id="cb-institution"
            label="Nama Institusi"
            hint="Opsional (misal: Bank BCA, GoPay)."
            error={fieldErrors.institution_name}
          >
            <Input
              id="cb-institution"
              type="text"
              placeholder="Contoh: Bank Central Asia"
              value={institutionName}
              onChange={(e) => setInstitutionName(e.target.value)}
              invalid={Boolean(fieldErrors.institution_name)}
              disabled={isSubmitting}
            />
          </FormFieldWrapper>

          <FormFieldWrapper
            id="cb-number"
            label="Nomor Rekening"
            hint={
              mode === "edit" && cashBank?.has_account_number
                ? `Tersimpan: ${cashBank.account_number}. Kosongkan jika tidak ingin mengubah.`
                : "Opsional. Nomor rekening tidak ditampilkan penuh di daftar."
            }
            error={fieldErrors.account_number}
          >
            <Input
              id="cb-number"
              type="text"
              placeholder={
                mode === "edit" && cashBank?.has_account_number
                  ? "Isi nomor baru untuk mengganti"
                  : "Contoh: 1234567890"
              }
              value={accountNumber}
              onChange={(e) => {
                setAccountNumber(e.target.value);
                if (e.target.value.trim() !== "") {
                  setClearAccountNumber(false);
                }
              }}
              invalid={Boolean(fieldErrors.account_number)}
              disabled={isSubmitting || clearAccountNumber}
            />
          </FormFieldWrapper>
        </div>

        {mode === "edit" && cashBank?.has_account_number ? (
          <div className="flex items-center space-x-2">
            <Checkbox
              id="cb-clear-number"
              checked={clearAccountNumber}
              onCheckedChange={(checked) => {
                const isChecked = checked === true;
                setClearAccountNumber(isChecked);
                if (isChecked) {
                  setAccountNumber("");
                }
              }}
              disabled={isSubmitting}
            />
            <Label
              htmlFor="cb-clear-number"
              className="text-xs font-normal text-muted-foreground"
            >
              Hapus nomor rekening tersimpan
            </Label>
          </div>
        ) : null}

        <FormFieldWrapper
          id="cb-description"
          label="Deskripsi"
          hint="Opsional. Catatan fungsi akun kas/bank."
          error={fieldErrors.description}
        >
          <Textarea
            id="cb-description"
            rows={3}
            placeholder="Contoh: Rekening utama untuk penerimaan dan pembayaran."
            value={description}
            onChange={(e) => setDescription(e.target.value)}
            invalid={Boolean(fieldErrors.description)}
            disabled={isSubmitting}
          />
        </FormFieldWrapper>

        <div className="flex items-center justify-between rounded-md border border-border px-3 py-2.5">
          <div>
            <p className="text-sm font-medium text-foreground">Status Aktif</p>
            <p className="text-xs text-muted-foreground">
              Akun nonaktif tetap mempertahankan histori pembukuan.
            </p>
          </div>
          <Switch
            id="cb-is-active"
            checked={isActive}
            onCheckedChange={setIsActive}
            disabled={isSubmitting}
            aria-label="Status Aktif"
          />
        </div>

        <DialogFooter className="pt-2">
          <Button
            type="button"
            variant="outline"
            onClick={() => onOpenChange(false)}
            disabled={isSubmitting}
          >
            Batal
          </Button>
          <Button type="submit" disabled={isSubmitting}>
            {isSubmitting ? (
              <>
                <Loader2 className="h-4 w-4 animate-spin" />
                <span>Menyimpan...</span>
              </>
            ) : mode === "edit" ? (
              <>
                <Save className="h-4 w-4" />
                <span>Simpan Perubahan</span>
              </>
            ) : (
              <>
                <Plus className="h-4 w-4" />
                <span>Simpan Akun</span>
              </>
            )}
          </Button>
        </DialogFooter>
      </form>
    </MasterDataFormDialog>
  );
}

interface CashBankDetailDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  workspaceId: string;
  cashBankId: string | null;
}

export function CashBankDetailDialog({
  open,
  onOpenChange,
  workspaceId,
  cashBankId,
}: CashBankDetailDialogProps) {
  const [detail, setDetail] = React.useState<CashBankAccount | null>(null);
  const [isLoading, setIsLoading] = React.useState(false);
  const [error, setError] = React.useState<string | null>(null);

  React.useEffect(() => {
    if (!open || !cashBankId) {
      setDetail(null);
      setError(null);
      return;
    }

    let cancelled = false;
    setIsLoading(true);
    setError(null);

    getCashBankAccountRequest(workspaceId, cashBankId)
      .then((res) => {
        if (!cancelled) {
          setDetail(res.cash_bank_account);
        }
      })
      .catch((err) => {
        if (!cancelled) {
          setError(
            err instanceof ApiError
              ? err.message
              : "Gagal memuat detail akun Kas & Bank.",
          );
        }
      })
      .finally(() => {
        if (!cancelled) {
          setIsLoading(false);
        }
      });

    return () => {
      cancelled = true;
    };
  }, [open, workspaceId, cashBankId]);

  return (
    <MasterDataFormDialog
      open={open}
      onOpenChange={onOpenChange}
      title="Detail Akun Kas & Bank"
      description="Informasi akun keuangan dan tautan COA pada workspace aktif."
    >
      {isLoading ? (
        <div className="space-y-3">
          <Skeleton className="h-5 w-48" />
          <Skeleton className="h-20 w-full" />
        </div>
      ) : error ? (
        <Alert variant="destructive">
          <AlertCircle className="h-4 w-4" />
          <AlertTitle>Gagal memuat detail</AlertTitle>
          <AlertDescription>{error}</AlertDescription>
        </Alert>
      ) : detail ? (
        <div className="space-y-4 text-sm">
          <div className="grid grid-cols-2 gap-3 rounded-lg border border-border bg-muted/30 p-3">
            <div>
              <p className="text-xs text-muted-foreground">Nama Akun</p>
              <p className="font-semibold text-foreground">{detail.name}</p>
            </div>
            <div>
              <p className="text-xs text-muted-foreground">Jenis Akun</p>
              <div className="mt-0.5">
                <Badge variant="outline">
                  {CASH_BANK_TYPE_LABELS[detail.account_type]}
                </Badge>
              </div>
            </div>
            <div>
              <p className="text-xs text-muted-foreground">Nama Institusi</p>
              <p className="font-medium">{detail.institution_name ?? "-"}</p>
            </div>
            <div>
              <p className="text-xs text-muted-foreground">
                Nomor Rekening (Tersamar)
              </p>
              <p className="font-mono font-medium">
                {detail.account_number ?? "-"}
              </p>
            </div>
            <div>
              <p className="text-xs text-muted-foreground">COA Terkait</p>
              <p className="font-medium">
                {detail.linked_coa
                  ? `${detail.linked_coa.code} — ${detail.linked_coa.name}`
                  : detail.linked_coa_id}
              </p>
            </div>
            <div>
              <p className="text-xs text-muted-foreground">Status</p>
              <div className="mt-0.5">
                <StatusBadge isActive={detail.is_active} />
              </div>
            </div>
          </div>

          <div>
            <p className="text-xs text-muted-foreground">Deskripsi</p>
            <p className="mt-1 text-foreground">
              {detail.description ?? "Tidak ada deskripsi."}
            </p>
          </div>

          <Alert>
            <Info className="h-4 w-4" />
            <AlertTitle>Saldo Akun</AlertTitle>
            <AlertDescription>
              Saldo berjalan akun ini akan dihitung dari catatan jurnal
              akuntansi pada phase transaksi & pelaporan.
            </AlertDescription>
          </Alert>

          <div className="flex flex-wrap justify-between gap-2 border-t border-border pt-3 text-xs text-muted-foreground">
            <span>
              Dibuat:{" "}
              {detail.created_at ? formatDateId(detail.created_at) : "-"}
            </span>
            <span>
              Diperbarui:{" "}
              {detail.updated_at ? formatDateId(detail.updated_at) : "-"}
            </span>
          </div>
        </div>
      ) : null}

      <DialogFooter>
        <Button
          type="button"
          variant="outline"
          onClick={() => onOpenChange(false)}
        >
          Tutup
        </Button>
      </DialogFooter>
    </MasterDataFormDialog>
  );
}
