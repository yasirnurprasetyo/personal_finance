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
  createCategoryRequest,
  getCategoryRequest,
  updateCategoryRequest,
} from "@/lib/api-client";
import { formatDateId } from "@/lib/format";
import {
  CATEGORY_TYPE_LABELS,
  CATEGORY_TYPE_OPTIONS,
} from "@/lib/master-data";
import type { Account, Category, CategoryType } from "@/types/master-data";

interface CategoryFormErrors {
  name?: string;
  type?: string;
  parent_id?: string;
  linked_coa_id?: string;
  description?: string;
}

function collectDescendantIds(
  allCategories: Category[],
  rootId: string,
): Set<string> {
  const excluded = new Set<string>([rootId]);
  const queue = [rootId];
  while (queue.length > 0) {
    const currentId = queue.shift();
    for (const item of allCategories) {
      if (item.parent_id === currentId && !excluded.has(item.id)) {
        excluded.add(item.id);
        queue.push(item.id);
      }
    }
  }
  return excluded;
}

interface CategoryFormDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  workspaceId: string;
  mode: "create" | "edit";
  category: Category | null;
  parentCandidates: Category[];
  coaAccounts: Account[];
  onSuccess: () => Promise<void>;
}

export function CategoryFormDialog({
  open,
  onOpenChange,
  workspaceId,
  mode,
  category,
  parentCandidates,
  coaAccounts,
  onSuccess,
}: CategoryFormDialogProps) {
  const { refreshUser } = useAuth();

  const [name, setName] = React.useState("");
  const [type, setType] = React.useState<CategoryType>("EXPENSE");
  const [parentId, setParentId] = React.useState<string>("NONE");
  const [linkedCoaId, setLinkedCoaId] = React.useState<string>("NONE");
  const [description, setDescription] = React.useState("");
  const [isActive, setIsActive] = React.useState(true);

  const [isSubmitting, setIsSubmitting] = React.useState(false);
  const [fieldErrors, setFieldErrors] = React.useState<CategoryFormErrors>({});
  const [formError, setFormError] = React.useState<string | null>(null);

  React.useEffect(() => {
    if (!open) {
      return;
    }

    if (mode === "edit" && category) {
      setName(category.name);
      setType(category.type);
      setParentId(category.parent_id ?? "NONE");
      setLinkedCoaId(category.linked_coa_id ?? "NONE");
      setDescription(category.description ?? "");
      setIsActive(category.is_active);
    } else {
      setName("");
      setType("EXPENSE");
      setParentId("NONE");
      setLinkedCoaId("NONE");
      setDescription("");
      setIsActive(true);
    }
    setFieldErrors({});
    setFormError(null);
  }, [open, mode, category]);

  const compatibleParents = React.useMemo(() => {
    const excluded =
      mode === "edit" && category
        ? collectDescendantIds(parentCandidates, category.id)
        : new Set<string>();

    return parentCandidates.filter(
      (candidate) => candidate.type === type && !excluded.has(candidate.id),
    );
  }, [mode, category, parentCandidates, type]);

  const compatibleCoaAccounts = React.useMemo(
    () => coaAccounts.filter((account) => account.account_type === type),
    [coaAccounts, type],
  );

  const handleTypeChange = (nextType: CategoryType) => {
    setType(nextType);
    // Reset pilihan induk dan COA tertaut yang tidak kompatibel saat jenis kategori berubah.
    setParentId((prev) => {
      if (prev === "NONE") {
        return "NONE";
      }
      const match = parentCandidates.find((c) => c.id === prev);
      return match && match.type === nextType ? prev : "NONE";
    });
    setLinkedCoaId((prev) => {
      if (prev === "NONE") {
        return "NONE";
      }
      const match = coaAccounts.find((a) => a.id === prev);
      return match && match.account_type === nextType ? prev : "NONE";
    });
    setFieldErrors((prev) => ({
      ...prev,
      type: undefined,
      parent_id: undefined,
      linked_coa_id: undefined,
    }));
  };

  const validateClient = (): boolean => {
    const errors: CategoryFormErrors = {};
    if (!name.trim()) {
      errors.name = "Nama kategori wajib diisi.";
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
        type,
        parent_id: parentId === "NONE" ? null : parentId,
        linked_coa_id: linkedCoaId === "NONE" ? null : linkedCoaId,
        description: description.trim() === "" ? null : description.trim(),
        is_active: isActive,
      };

      const response =
        mode === "edit" && category
          ? await updateCategoryRequest(workspaceId, category.id, payload)
          : await createCategoryRequest(workspaceId, payload);

      toast.success(
        response.message ??
          (mode === "edit"
            ? "Kategori berhasil diperbarui."
            : "Kategori berhasil dibuat."),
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
          type: error.errors.type?.[0],
          parent_id: error.errors.parent_id?.[0],
          linked_coa_id: error.errors.linked_coa_id?.[0],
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
      title={mode === "edit" ? "Ubah Kategori" : "Tambah Kategori"}
      description={
        mode === "edit"
          ? "Perbarui klasifikasi kategori dan tautan akun COA."
          : "Tambahkan kategori pemasukan atau pengeluaran untuk workspace aktif."
      }
    >
      <form onSubmit={handleSubmit} className="space-y-4" noValidate>
        {formError ? (
          <Alert variant="destructive">
            <AlertCircle className="h-4 w-4" />
            <AlertTitle>Gagal menyimpan kategori</AlertTitle>
            <AlertDescription>{formError}</AlertDescription>
          </Alert>
        ) : null}

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FormFieldWrapper
            id="category-name"
            label="Nama Kategori"
            required
            error={fieldErrors.name}
          >
            <Input
              id="category-name"
              type="text"
              placeholder="Contoh: Belanja Rumah Tangga"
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
            id="category-type"
            label="Jenis Kategori"
            required
            error={fieldErrors.type}
          >
            <Select
              value={type}
              onValueChange={(value) => handleTypeChange(value as CategoryType)}
              disabled={isSubmitting}
            >
              <SelectTrigger
                id="category-type"
                invalid={Boolean(fieldErrors.type)}
              >
                <SelectValue placeholder="Pilih jenis kategori" />
              </SelectTrigger>
              <SelectContent>
                {CATEGORY_TYPE_OPTIONS.map((option) => (
                  <SelectItem key={option.value} value={option.value}>
                    {option.label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </FormFieldWrapper>
        </div>

        <FormFieldWrapper
          id="category-parent"
          label="Kategori Induk"
          hint={`Hanya menampilkan kategori induk bertipe ${CATEGORY_TYPE_LABELS[type]}.`}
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
              id="category-parent"
              invalid={Boolean(fieldErrors.parent_id)}
            >
              <SelectValue placeholder="Tanpa kategori induk" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="NONE">Tanpa kategori induk</SelectItem>
              {compatibleParents.map((parent) => (
                <SelectItem key={parent.id} value={parent.id}>
                  {parent.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </FormFieldWrapper>

        <FormFieldWrapper
          id="category-linked-coa"
          label="Akun COA Terkait"
          hint={
            type === "INCOME"
              ? "Opsional. Hanya akun COA bertipe Pendapatan (INCOME) yang dapat ditautkan."
              : "Opsional. Hanya akun COA bertipe Beban (EXPENSE) yang dapat ditautkan."
          }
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
              id="category-linked-coa"
              invalid={Boolean(fieldErrors.linked_coa_id)}
            >
              <SelectValue placeholder="Tidak ditautkan ke COA" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="NONE">Tidak ditautkan ke COA</SelectItem>
              {compatibleCoaAccounts.map((account) => (
                <SelectItem key={account.id} value={account.id}>
                  {account.code} — {account.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </FormFieldWrapper>

        <FormFieldWrapper
          id="category-description"
          label="Deskripsi"
          hint="Opsional. Keterangan penggunaan kategori ini."
          error={fieldErrors.description}
        >
          <Textarea
            id="category-description"
            rows={3}
            placeholder="Contoh: Pengeluaran kebutuhan pokok dan tagihan rutin."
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
              Kategori nonaktif disembunyikan dari pilihan transaksi baru.
            </p>
          </div>
          <Switch
            id="category-is-active"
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
                <span>Simpan Kategori</span>
              </>
            )}
          </Button>
        </DialogFooter>
      </form>
    </MasterDataFormDialog>
  );
}

interface CategoryDetailDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  workspaceId: string;
  categoryId: string | null;
}

export function CategoryDetailDialog({
  open,
  onOpenChange,
  workspaceId,
  categoryId,
}: CategoryDetailDialogProps) {
  const [detail, setDetail] = React.useState<Category | null>(null);
  const [isLoading, setIsLoading] = React.useState(false);
  const [error, setError] = React.useState<string | null>(null);

  React.useEffect(() => {
    if (!open || !categoryId) {
      setDetail(null);
      setError(null);
      return;
    }

    let cancelled = false;
    setIsLoading(true);
    setError(null);

    getCategoryRequest(workspaceId, categoryId)
      .then((res) => {
        if (!cancelled) {
          setDetail(res.category);
        }
      })
      .catch((err) => {
        if (!cancelled) {
          setError(
            err instanceof ApiError
              ? err.message
              : "Gagal memuat detail kategori.",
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
  }, [open, workspaceId, categoryId]);

  return (
    <MasterDataFormDialog
      open={open}
      onOpenChange={onOpenChange}
      title="Detail Kategori"
      description="Informasi klasifikasi kategori, induk, dan akun COA tertaut."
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
              <p className="text-xs text-muted-foreground">Nama Kategori</p>
              <p className="font-semibold text-foreground">{detail.name}</p>
            </div>
            <div>
              <p className="text-xs text-muted-foreground">Jenis</p>
              <div className="mt-0.5">
                <Badge
                  variant={detail.type === "INCOME" ? "success" : "warning"}
                >
                  {CATEGORY_TYPE_LABELS[detail.type]}
                </Badge>
              </div>
            </div>
            <div>
              <p className="text-xs text-muted-foreground">Kategori Induk</p>
              <p className="font-medium">
                {detail.parent ? detail.parent.name : "-"}
              </p>
            </div>
            <div>
              <p className="text-xs text-muted-foreground">Akun COA Terkait</p>
              <p className="font-medium">
                {detail.linked_coa
                  ? `${detail.linked_coa.code} — ${detail.linked_coa.name}`
                  : "-"}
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

          {detail.children && detail.children.length > 0 ? (
            <div>
              <p className="mb-1.5 text-xs text-muted-foreground">
                Sub-Kategori ({detail.children.length})
              </p>
              <ul className="space-y-1 rounded-md border border-border p-2.5 text-xs">
                {detail.children.map((child) => (
                  <li
                    key={child.id}
                    className="flex items-center justify-between gap-2"
                  >
                    <span className="font-medium">{child.name}</span>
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
