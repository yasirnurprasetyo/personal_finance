"use client";

import * as React from "react";
import { AlertCircle, Loader2, Plus, Save, ShieldCheck } from "lucide-react";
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
  createPaymentMethodRequest,
  getPaymentMethodRequest,
  updatePaymentMethodRequest,
} from "@/lib/api-client";
import { formatDateId } from "@/lib/format";
import {
  PAYMENT_METHOD_TYPE_LABELS,
  PAYMENT_METHOD_TYPE_OPTIONS,
} from "@/lib/master-data";
import type { PaymentMethod, PaymentMethodType } from "@/types/master-data";

interface PaymentMethodFormErrors {
  name?: string;
  method_type?: string;
  description?: string;
}

interface PaymentMethodFormDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  workspaceId: string;
  mode: "create" | "edit";
  method: PaymentMethod | null;
  onSuccess: () => Promise<void>;
}

export function PaymentMethodFormDialog({
  open,
  onOpenChange,
  workspaceId,
  mode,
  method,
  onSuccess,
}: PaymentMethodFormDialogProps) {
  const { refreshUser } = useAuth();

  const [name, setName] = React.useState("");
  const [methodType, setMethodType] =
    React.useState<PaymentMethodType>("BANK_TRANSFER");
  const [description, setDescription] = React.useState("");
  const [isActive, setIsActive] = React.useState(true);

  const [isSubmitting, setIsSubmitting] = React.useState(false);
  const [fieldErrors, setFieldErrors] = React.useState<PaymentMethodFormErrors>(
    {},
  );
  const [formError, setFormError] = React.useState<string | null>(null);

  React.useEffect(() => {
    if (!open) {
      return;
    }

    if (mode === "edit" && method) {
      setName(method.name);
      setMethodType(method.method_type);
      setDescription(method.description ?? "");
      setIsActive(method.is_active);
    } else {
      setName("");
      setMethodType("BANK_TRANSFER");
      setDescription("");
      setIsActive(true);
    }
    setFieldErrors({});
    setFormError(null);
  }, [open, mode, method]);

  const validateClient = (): boolean => {
    const errors: PaymentMethodFormErrors = {};
    if (!name.trim()) {
      errors.name = "Nama metode pembayaran wajib diisi.";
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
        name: name.trim(),
        method_type: methodType,
        description: description.trim() === "" ? null : description.trim(),
        is_active: isActive,
      };

      const response =
        mode === "edit" && method
          ? await updatePaymentMethodRequest(workspaceId, method.id, payload)
          : await createPaymentMethodRequest(workspaceId, payload);

      toast.success(
        response.message ??
          (mode === "edit"
            ? "Metode pembayaran berhasil diperbarui."
            : "Metode pembayaran berhasil dibuat."),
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
          method_type: error.errors.method_type?.[0],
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
        mode === "edit"
          ? "Ubah Metode Pembayaran"
          : "Tambah Metode Pembayaran"
      }
      description="Metode pembayaran menjelaskan cara pembayaran transaksi dan bukan merupakan akun keuangan."
    >
      <form onSubmit={handleSubmit} className="space-y-4" noValidate>
        {formError ? (
          <Alert variant="destructive">
            <AlertCircle className="h-4 w-4" />
            <AlertTitle>Gagal menyimpan metode pembayaran</AlertTitle>
            <AlertDescription>{formError}</AlertDescription>
          </Alert>
        ) : null}

        <Alert>
          <ShieldCheck className="h-4 w-4" />
          <AlertTitle>Keamanan Data Pembayaran</AlertTitle>
          <AlertDescription>
            Jangan masukkan nomor kartu, PIN, CVV, atau kata sandi pembayaran di
            kolom mana pun.
          </AlertDescription>
        </Alert>

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FormFieldWrapper
            id="pm-name"
            label="Nama Metode"
            required
            error={fieldErrors.name}
          >
            <Input
              id="pm-name"
              type="text"
              placeholder="Contoh: Transfer BCA / QRIS"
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
            id="pm-type"
            label="Jenis Metode"
            required
            error={fieldErrors.method_type}
          >
            <Select
              value={methodType}
              onValueChange={(value) => {
                setMethodType(value as PaymentMethodType);
                if (fieldErrors.method_type) {
                  setFieldErrors((prev) => ({
                    ...prev,
                    method_type: undefined,
                  }));
                }
              }}
              disabled={isSubmitting}
            >
              <SelectTrigger
                id="pm-type"
                invalid={Boolean(fieldErrors.method_type)}
              >
                <SelectValue placeholder="Pilih jenis metode" />
              </SelectTrigger>
              <SelectContent>
                {PAYMENT_METHOD_TYPE_OPTIONS.map((option) => (
                  <SelectItem key={option.value} value={option.value}>
                    {option.label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </FormFieldWrapper>
        </div>

        <FormFieldWrapper
          id="pm-description"
          label="Deskripsi"
          hint="Opsional. Keterangan singkat penggunaan metode pembayaran ini."
          error={fieldErrors.description}
        >
          <Textarea
            id="pm-description"
            rows={3}
            placeholder="Contoh: Pembayaran non-tunai melalui QRIS atau transfer antar bank."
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
              Metode nonaktif tidak ditampilkan pada pilihan pencatatan baru.
            </p>
          </div>
          <Switch
            id="pm-is-active"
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
                <span>Simpan Metode</span>
              </>
            )}
          </Button>
        </DialogFooter>
      </form>
    </MasterDataFormDialog>
  );
}

interface PaymentMethodDetailDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  workspaceId: string;
  methodId: string | null;
}

export function PaymentMethodDetailDialog({
  open,
  onOpenChange,
  workspaceId,
  methodId,
}: PaymentMethodDetailDialogProps) {
  const [detail, setDetail] = React.useState<PaymentMethod | null>(null);
  const [isLoading, setIsLoading] = React.useState(false);
  const [error, setError] = React.useState<string | null>(null);

  React.useEffect(() => {
    if (!open || !methodId) {
      setDetail(null);
      setError(null);
      return;
    }

    let cancelled = false;
    setIsLoading(true);
    setError(null);

    getPaymentMethodRequest(workspaceId, methodId)
      .then((res) => {
        if (!cancelled) {
          setDetail(res.payment_method);
        }
      })
      .catch((err) => {
        if (!cancelled) {
          setError(
            err instanceof ApiError
              ? err.message
              : "Gagal memuat detail metode pembayaran.",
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
  }, [open, workspaceId, methodId]);

  return (
    <MasterDataFormDialog
      open={open}
      onOpenChange={onOpenChange}
      title="Detail Metode Pembayaran"
      description="Informasi klasifikasi dan status metode pembayaran."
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
              <p className="text-xs text-muted-foreground">Nama Metode</p>
              <p className="font-semibold text-foreground">{detail.name}</p>
            </div>
            <div>
              <p className="text-xs text-muted-foreground">Jenis Metode</p>
              <div className="mt-0.5">
                <Badge variant="outline">
                  {PAYMENT_METHOD_TYPE_LABELS[detail.method_type]}
                </Badge>
              </div>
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
