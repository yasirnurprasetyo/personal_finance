"use client";

import * as React from "react";
import { AlertCircle, Loader2, Plus, Save } from "lucide-react";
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
  createRelatedPartyRequest,
  getRelatedPartyRequest,
  updateRelatedPartyRequest,
} from "@/lib/api-client";
import { formatDateId } from "@/lib/format";
import { PARTY_TYPE_LABELS, PARTY_TYPE_OPTIONS } from "@/lib/master-data";
import type { PartyType, RelatedParty } from "@/types/master-data";

interface RelatedPartyFormErrors {
  name?: string;
  party_type?: string;
  email?: string;
  phone?: string;
  address?: string;
  notes?: string;
}

interface RelatedPartyFormDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  workspaceId: string;
  mode: "create" | "edit";
  party: RelatedParty | null;
  onSuccess: () => Promise<void>;
}

export function RelatedPartyFormDialog({
  open,
  onOpenChange,
  workspaceId,
  mode,
  party,
  onSuccess,
}: RelatedPartyFormDialogProps) {
  const { refreshUser } = useAuth();

  const [name, setName] = React.useState("");
  const [partyType, setPartyType] = React.useState<PartyType>("CUSTOMER");
  const [email, setEmail] = React.useState("");
  const [phone, setPhone] = React.useState("");
  const [address, setAddress] = React.useState("");
  const [notes, setNotes] = React.useState("");
  const [isActive, setIsActive] = React.useState(true);

  const [isSubmitting, setIsSubmitting] = React.useState(false);
  const [fieldErrors, setFieldErrors] = React.useState<RelatedPartyFormErrors>(
    {},
  );
  const [formError, setFormError] = React.useState<string | null>(null);

  React.useEffect(() => {
    if (!open) {
      return;
    }

    if (mode === "edit" && party) {
      setName(party.name);
      setPartyType(party.party_type);
      setEmail(party.email ?? "");
      setPhone(party.phone ?? "");
      setAddress(party.address ?? "");
      setNotes(party.notes ?? "");
      setIsActive(party.is_active);
    } else {
      setName("");
      setPartyType("CUSTOMER");
      setEmail("");
      setPhone("");
      setAddress("");
      setNotes("");
      setIsActive(true);
    }
    setFieldErrors({});
    setFormError(null);
  }, [open, mode, party]);

  const validateClient = (): boolean => {
    const errors: RelatedPartyFormErrors = {};
    if (!name.trim()) {
      errors.name = "Nama pihak terkait wajib diisi.";
    }
    const trimmedEmail = email.trim();
    if (trimmedEmail !== "" && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(trimmedEmail)) {
      errors.email = "Format email tidak valid.";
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
        party_type: partyType,
        email: email.trim() === "" ? null : email.trim(),
        phone: phone.trim() === "" ? null : phone.trim(),
        address: address.trim() === "" ? null : address.trim(),
        notes: notes.trim() === "" ? null : notes.trim(),
        is_active: isActive,
      };

      const response =
        mode === "edit" && party
          ? await updateRelatedPartyRequest(workspaceId, party.id, payload)
          : await createRelatedPartyRequest(workspaceId, payload);

      toast.success(
        response.message ??
          (mode === "edit"
            ? "Pihak terkait berhasil diperbarui."
            : "Pihak terkait berhasil dibuat."),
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
          party_type: error.errors.party_type?.[0],
          email: error.errors.email?.[0],
          phone: error.errors.phone?.[0],
          address: error.errors.address?.[0],
          notes: error.errors.notes?.[0],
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
      title={mode === "edit" ? "Ubah Pihak Terkait" : "Tambah Pihak Terkait"}
      description="Simpan data pelanggan, pemasok, karyawan, atau pihak terkait lainnya."
    >
      <form onSubmit={handleSubmit} className="space-y-4" noValidate>
        {formError ? (
          <Alert variant="destructive">
            <AlertCircle className="h-4 w-4" />
            <AlertTitle>Gagal menyimpan pihak terkait</AlertTitle>
            <AlertDescription>{formError}</AlertDescription>
          </Alert>
        ) : null}

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FormFieldWrapper
            id="party-name"
            label="Nama"
            required
            error={fieldErrors.name}
          >
            <Input
              id="party-name"
              type="text"
              placeholder="Contoh: PT Sumber Makmur"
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
            id="party-type"
            label="Jenis Pihak"
            required
            error={fieldErrors.party_type}
          >
            <Select
              value={partyType}
              onValueChange={(value) => {
                setPartyType(value as PartyType);
                if (fieldErrors.party_type) {
                  setFieldErrors((prev) => ({ ...prev, party_type: undefined }));
                }
              }}
              disabled={isSubmitting}
            >
              <SelectTrigger
                id="party-type"
                invalid={Boolean(fieldErrors.party_type)}
              >
                <SelectValue placeholder="Pilih jenis pihak" />
              </SelectTrigger>
              <SelectContent>
                {PARTY_TYPE_OPTIONS.map((option) => (
                  <SelectItem key={option.value} value={option.value}>
                    {option.label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </FormFieldWrapper>
        </div>

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FormFieldWrapper
            id="party-email"
            label="Email"
            hint="Opsional."
            error={fieldErrors.email}
          >
            <Input
              id="party-email"
              type="email"
              placeholder="nama@perusahaan.com"
              value={email}
              onChange={(e) => {
                setEmail(e.target.value);
                if (fieldErrors.email) {
                  setFieldErrors((prev) => ({ ...prev, email: undefined }));
                }
              }}
              invalid={Boolean(fieldErrors.email)}
              disabled={isSubmitting}
            />
          </FormFieldWrapper>

          <FormFieldWrapper
            id="party-phone"
            label="Nomor Telepon"
            hint="Opsional."
            error={fieldErrors.phone}
          >
            <Input
              id="party-phone"
              type="text"
              placeholder="Contoh: 081234567890"
              value={phone}
              onChange={(e) => setPhone(e.target.value)}
              invalid={Boolean(fieldErrors.phone)}
              disabled={isSubmitting}
            />
          </FormFieldWrapper>
        </div>

        <FormFieldWrapper
          id="party-address"
          label="Alamat"
          hint="Opsional."
          error={fieldErrors.address}
        >
          <Textarea
            id="party-address"
            rows={2}
            placeholder="Alamat lengkap pihak terkait"
            value={address}
            onChange={(e) => setAddress(e.target.value)}
            invalid={Boolean(fieldErrors.address)}
            disabled={isSubmitting}
          />
        </FormFieldWrapper>

        <FormFieldWrapper
          id="party-notes"
          label="Catatan"
          hint="Opsional. Catatan tambahan mengenai pihak terkait."
          error={fieldErrors.notes}
        >
          <Textarea
            id="party-notes"
            rows={2}
            placeholder="Contoh: Pemasok perlengkapan kantor bulanan"
            value={notes}
            onChange={(e) => setNotes(e.target.value)}
            invalid={Boolean(fieldErrors.notes)}
            disabled={isSubmitting}
          />
        </FormFieldWrapper>

        <div className="flex items-center justify-between rounded-md border border-border px-3 py-2.5">
          <div>
            <p className="text-sm font-medium text-foreground">Status Aktif</p>
            <p className="text-xs text-muted-foreground">
              Pihak terkait nonaktif tetap tersimpan pada riwayat transaksi.
            </p>
          </div>
          <Switch
            id="party-is-active"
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
                <span>Simpan Pihak Terkait</span>
              </>
            )}
          </Button>
        </DialogFooter>
      </form>
    </MasterDataFormDialog>
  );
}

interface RelatedPartyDetailDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  workspaceId: string;
  partyId: string | null;
}

export function RelatedPartyDetailDialog({
  open,
  onOpenChange,
  workspaceId,
  partyId,
}: RelatedPartyDetailDialogProps) {
  const [detail, setDetail] = React.useState<RelatedParty | null>(null);
  const [isLoading, setIsLoading] = React.useState(false);
  const [error, setError] = React.useState<string | null>(null);

  React.useEffect(() => {
    if (!open || !partyId) {
      setDetail(null);
      setError(null);
      return;
    }

    let cancelled = false;
    setIsLoading(true);
    setError(null);

    getRelatedPartyRequest(workspaceId, partyId)
      .then((res) => {
        if (!cancelled) {
          setDetail(res.party);
        }
      })
      .catch((err) => {
        if (!cancelled) {
          setError(
            err instanceof ApiError
              ? err.message
              : "Gagal memuat detail pihak terkait.",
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
  }, [open, workspaceId, partyId]);

  return (
    <MasterDataFormDialog
      open={open}
      onOpenChange={onOpenChange}
      title="Detail Pihak Terkait"
      description="Informasi lengkap kontak dan status pihak terkait."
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
              <p className="text-xs text-muted-foreground">Nama</p>
              <p className="font-semibold text-foreground">{detail.name}</p>
            </div>
            <div>
              <p className="text-xs text-muted-foreground">Jenis Pihak</p>
              <div className="mt-0.5">
                <Badge variant="outline">
                  {PARTY_TYPE_LABELS[detail.party_type]}
                </Badge>
              </div>
            </div>
            <div>
              <p className="text-xs text-muted-foreground">Email</p>
              <p className="font-medium">{detail.email ?? "-"}</p>
            </div>
            <div>
              <p className="text-xs text-muted-foreground">Nomor Telepon</p>
              <p className="font-medium">{detail.phone ?? "-"}</p>
            </div>
            <div>
              <p className="text-xs text-muted-foreground">Status</p>
              <div className="mt-0.5">
                <StatusBadge isActive={detail.is_active} />
              </div>
            </div>
          </div>

          <div>
            <p className="text-xs text-muted-foreground">Alamat</p>
            <p className="mt-1 text-foreground">
              {detail.address ?? "Tidak ada alamat."}
            </p>
          </div>

          <div>
            <p className="text-xs text-muted-foreground">Catatan</p>
            <p className="mt-1 text-foreground">
              {detail.notes ?? "Tidak ada catatan."}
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
