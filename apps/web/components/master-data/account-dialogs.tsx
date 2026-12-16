"use client";

import * as React from "react";
import {
  AlertCircle,
  Loader2,
  Lock,
  Plus,
  Save,
} from "lucide-react";
import { toast } from "sonner";
import { MasterDataFormDialog } from "@/components/master-data/master-data-form-dialog";
import { StatusBadge } from "@/components/master-data/status-badge";
import { FormFieldWrapper } from "@/components/patterns/form-field";
import { useAuth } from "@/components/providers/auth-provider";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { DialogFooter } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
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
  createAccountRequest,
  getAccountRequest,
  updateAccountRequest,
} from "@/lib/api-client";
import { formatDateId } from "@/lib/format";
import {
  ACCOUNT_TYPE_LABELS,
  ACCOUNT_TYPE_OPTIONS,
  getExpectedNormalBalance,
  NORMAL_BALANCE_LABELS,
  NORMAL_BALANCE_OPTIONS,
} from "@/lib/master-data";
import type {
  Account,
  AccountType,
  NormalBalance,
} from "@/types/master-data";

interface AccountFormErrors {
  code?: string;
  name?: string;
  account_type?: string;
  normal_balance?: string;
  parent_id?: string;
  description?: string;
}

function collectDescendantIds(
  allAccounts: Account[],
  rootId: string,
): Set<string> {
  const excluded = new Set<string>([rootId]);
  const queue = [rootId];
  while (queue.length > 0) {
    const currentId = queue.shift();
    for (const item of allAccounts) {
      if (item.parent_id === currentId && !excluded.has(item.id)) {
        excluded.add(item.id);
        queue.push(item.id);
      }
    }
  }
  return excluded;
}

interface AccountFormDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  workspaceId: string;
  mode: "create" | "edit";
  account: Account | null;
  parentCandidates: Account[];
  onSuccess: () => Promise<void>;
}

export function AccountFormDialog({
  open,
  onOpenChange,
  workspaceId,
  mode,
  account,
  parentCandidates,
  onSuccess,
}: AccountFormDialogProps) {
  const { refreshUser } = useAuth();

  const [code, setCode] = React.useState("");
  const [name, setName] = React.useState("");
  const [accountType, setAccountType] = React.useState<AccountType>("ASSET");
  const [normalBalance, setNormalBalance] =
    React.useState<NormalBalance>("DEBIT");
  const [parentId, setParentId] = React.useState<string>("NONE");
  const [description, setDescription] = React.useState("");
  const [isActive, setIsActive] = React.useState(true);

  const [isSubmitting, setIsSubmitting] = React.useState(false);
  const [fieldErrors, setFieldErrors] = React.useState<AccountFormErrors>({});
  const [formError, setFormError] = React.useState<string | null>(null);

  React.useEffect(() => {
    if (!open) {
      return;
    }

    if (mode === "edit" && account) {
      setCode(account.code);
      setName(account.name);
      setAccountType(account.account_type);
      setNormalBalance(account.normal_balance);
      setParentId(account.parent_id ?? "NONE");
      setDescription(account.description ?? "");
      setIsActive(account.is_active);
    } else {
      setCode("");
      setName("");
      setAccountType("ASSET");
      setNormalBalance("DEBIT");
      setParentId("NONE");
      setDescription("");
      setIsActive(true);
    }
    setFieldErrors({});
    setFormError(null);
  }, [open, mode, account]);

  const availableParents = React.useMemo(() => {
    if (mode === "edit" && account) {
      const excluded = collectDescendantIds(parentCandidates, account.id);
      return parentCandidates.filter((candidate) => !excluded.has(candidate.id));
    }
    return parentCandidates;
  }, [mode, account, parentCandidates]);

  const handleAccountTypeChange = (nextType: AccountType) => {
    setAccountType(nextType);
    setNormalBalance(getExpectedNormalBalance(nextType));
    setFieldErrors((prev) => ({
      ...prev,
      account_type: undefined,
      normal_balance: undefined,
    }));
  };

  const validateClient = (): boolean => {
    const errors: AccountFormErrors = {};
    if (!code.trim()) {
      errors.code = "Kode akun wajib diisi.";
    }
    if (!name.trim()) {
      errors.name = "Nama akun wajib diisi.";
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
      const payload = {
        code: code.trim(),
        name: name.trim(),
        account_type: accountType,
        normal_balance: normalBalance,
        parent_id: parentId === "NONE" ? null : parentId,
        description: description.trim() === "" ? null : description.trim(),
        is_active: isActive,
      };

      const response =
        mode === "edit" && account
          ? await updateAccountRequest(workspaceId, account.id, payload)
          : await createAccountRequest(workspaceId, payload);

      toast.success(
        response.message ??
          (mode === "edit"
            ? "Akun berhasil diperbarui."
            : "Akun berhasil dibuat."),
      );
      await onSuccess();
      onOpenChange(false);
    } catch (error) {
      if (error instanceof ApiError) {
        if (error.status === 401) {
          await refreshUser();
        }
        setFieldErrors({
          code: error.errors.code?.[0],
          name: error.errors.name?.[0],
          account_type: error.errors.account_type?.[0],
          normal_balance: error.errors.normal_balance?.[0],
          parent_id: error.errors.parent_id?.[0],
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
      title={mode === "edit" ? "Ubah Akun COA" : "Tambah Akun COA"}
      description={
        mode === "edit"
          ? "Perbarui rincian akun pada Bagan Akun workspace aktif."
          : "Tambahkan akun baru ke Bagan Akun workspace aktif."
      }
    >
      <form onSubmit={handleSubmit} className="space-y-4" noValidate>
        {formError ? (
          <Alert variant="destructive">
            <AlertCircle className="h-4 w-4" />
            <AlertTitle>Gagal menyimpan akun</AlertTitle>
            <AlertDescription>{formError}</AlertDescription>
          </Alert>
        ) : null}

        {mode === "edit" && account?.is_system ? (
          <Alert>
            <Lock className="h-4 w-4" />
            <AlertTitle>Akun Sistem (Baca-Saja)</AlertTitle>
            <AlertDescription>
              Akun ini berstatus akun sistem sehingga tidak dapat dihapus dan
              status sistemnya tidak dapat diubah.
            </AlertDescription>
          </Alert>
        ) : null}

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FormFieldWrapper
            id="coa-code"
            label="Kode Akun"
            required
            error={fieldErrors.code}
          >
            <Input
              id="coa-code"
              type="text"
              placeholder="Contoh: 1101"
              value={code}
              onChange={(e) => {
                setCode(e.target.value);
                if (fieldErrors.code) {
                  setFieldErrors((prev) => ({ ...prev, code: undefined }));
                }
              }}
              invalid={Boolean(fieldErrors.code)}
              disabled={isSubmitting}
              required
            />
          </FormFieldWrapper>

          <FormFieldWrapper
            id="coa-name"
            label="Nama Akun"
            required
            error={fieldErrors.name}
          >
            <Input
              id="coa-name"
              type="text"
              placeholder="Contoh: Kas Utama"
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
        </div>

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FormFieldWrapper
            id="coa-account-type"
            label="Tipe Akun"
            required
            error={fieldErrors.account_type}
          >
            <Select
              value={accountType}
              onValueChange={(value) =>
                handleAccountTypeChange(value as AccountType)
              }
              disabled={isSubmitting}
            >
              <SelectTrigger
                id="coa-account-type"
                invalid={Boolean(fieldErrors.account_type)}
              >
                <SelectValue placeholder="Pilih tipe akun" />
              </SelectTrigger>
              <SelectContent>
                {ACCOUNT_TYPE_OPTIONS.map((option) => (
                  <SelectItem key={option.value} value={option.value}>
                    {option.label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </FormFieldWrapper>

          <FormFieldWrapper
            id="coa-normal-balance"
            label="Saldo Normal"
            required
            hint={`Otomatis mengikuti tipe ${ACCOUNT_TYPE_LABELS[accountType]} (${NORMAL_BALANCE_LABELS[getExpectedNormalBalance(accountType)]}).`}
            error={fieldErrors.normal_balance}
          >
            <Select
              value={normalBalance}
              onValueChange={(value) => {
                setNormalBalance(value as NormalBalance);
                if (fieldErrors.normal_balance) {
                  setFieldErrors((prev) => ({
                    ...prev,
                    normal_balance: undefined,
                  }));
                }
              }}
              disabled={isSubmitting}
            >
              <SelectTrigger
                id="coa-normal-balance"
                invalid={Boolean(fieldErrors.normal_balance)}
              >
                <SelectValue placeholder="Pilih saldo normal" />
              </SelectTrigger>
              <SelectContent>
                {NORMAL_BALANCE_OPTIONS.map((option) => (
                  <SelectItem key={option.value} value={option.value}>
                    {option.label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </FormFieldWrapper>
        </div>

        <FormFieldWrapper
          id="coa-parent"
          label="Akun Induk"
          hint="Opsional. Pilih akun induk dalam workspace yang sama."
          error={fieldErrors.parent_id}
        >
          <Select
            value={parentId}
            onValueChange={(value) => {
              setParentId(value);
              if (fieldErrors.parent_id) {
                setFieldErrors((prev) => ({ ...prev, parent_id: undefined }));
              }
            }}
            disabled={isSubmitting}
          >
            <SelectTrigger
              id="coa-parent"
              invalid={Boolean(fieldErrors.parent_id)}
            >
              <SelectValue placeholder="Tanpa akun induk" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="NONE">Tanpa akun induk</SelectItem>
              {availableParents.map((parent) => (
                <SelectItem key={parent.id} value={parent.id}>
                  {parent.code} — {parent.name} (
                  {ACCOUNT_TYPE_LABELS[parent.account_type]})
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </FormFieldWrapper>

        <FormFieldWrapper
          id="coa-description"
          label="Deskripsi"
          hint="Opsional. Catatan fungsi atau cakupan akun."
          error={fieldErrors.description}
        >
          <Textarea
            id="coa-description"
            rows={3}
            placeholder="Contoh: Digunakan untuk mencatat kas tunai operasional."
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
              Akun nonaktif tidak disarankan untuk transaksi baru.
            </p>
          </div>
          <Switch
            id="coa-is-active"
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

interface AccountDetailDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  workspaceId: string;
  accountId: string | null;
}

export function AccountDetailDialog({
  open,
  onOpenChange,
  workspaceId,
  accountId,
}: AccountDetailDialogProps) {
  const [detail, setDetail] = React.useState<Account | null>(null);
  const [isLoading, setIsLoading] = React.useState(false);
  const [error, setError] = React.useState<string | null>(null);

  React.useEffect(() => {
    if (!open || !accountId) {
      setDetail(null);
      setError(null);
      return;
    }

    let cancelled = false;
    setIsLoading(true);
    setError(null);

    getAccountRequest(workspaceId, accountId)
      .then((res) => {
        if (!cancelled) {
          setDetail(res.account);
        }
      })
      .catch((err) => {
        if (!cancelled) {
          setError(
            err instanceof ApiError
              ? err.message
              : "Gagal memuat detail akun.",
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
  }, [open, workspaceId, accountId]);

  return (
    <MasterDataFormDialog
      open={open}
      onOpenChange={onOpenChange}
      title="Detail Akun COA"
      description="Informasi lengkap struktur dan status akun."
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
              <p className="text-xs text-muted-foreground">Kode Akun</p>
              <p className="font-mono font-semibold text-foreground">
                {detail.code}
              </p>
            </div>
            <div>
              <p className="text-xs text-muted-foreground">Nama Akun</p>
              <p className="font-semibold text-foreground">{detail.name}</p>
            </div>
            <div>
              <p className="text-xs text-muted-foreground">Tipe Akun</p>
              <p className="font-medium">
                {ACCOUNT_TYPE_LABELS[detail.account_type]}
              </p>
            </div>
            <div>
              <p className="text-xs text-muted-foreground">Saldo Normal</p>
              <p className="font-medium">
                {NORMAL_BALANCE_LABELS[detail.normal_balance]}
              </p>
            </div>
            <div>
              <p className="text-xs text-muted-foreground">Status</p>
              <div className="mt-0.5 flex flex-wrap items-center gap-1.5">
                <StatusBadge isActive={detail.is_active} />
                {detail.is_system ? (
                  <Badge variant="outline">Akun Sistem</Badge>
                ) : (
                  <Badge variant="outline">Akun Kustom</Badge>
                )}
              </div>
            </div>
            <div>
              <p className="text-xs text-muted-foreground">Akun Induk</p>
              <p className="font-medium">
                {detail.parent
                  ? `${detail.parent.code} — ${detail.parent.name}`
                  : "-"}
              </p>
            </div>
          </div>

          <div>
            <p className="text-xs text-muted-foreground">Deskripsi</p>
            <p className="mt-1 text-foreground">
              {detail.description ?? "Tidak ada deskripsi."}
            </p>
          </div>

          {detail.children && detail.children.length > 0 ? (
            <div>
              <p className="mb-1.5 text-xs text-muted-foreground">
                Sub-Akun ({detail.children.length})
              </p>
              <ul className="space-y-1 rounded-md border border-border p-2.5 text-xs">
                {detail.children.map((child) => (
                  <li
                    key={child.id}
                    className="flex items-center justify-between gap-2"
                  >
                    <span>
                      <span className="font-mono font-medium">
                        {child.code}
                      </span>{" "}
                      — {child.name}
                    </span>
                    <StatusBadge isActive={child.is_active} />
                  </li>
                ))}
              </ul>
            </div>
          ) : null}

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
