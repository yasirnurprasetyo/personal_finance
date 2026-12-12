"use client";

import * as React from "react";
import { AlertCircle, Loader2, Plus, Save } from "lucide-react";
import { toast } from "sonner";
import { FormFieldWrapper } from "@/components/patterns/form-field";
import { useWorkspace } from "@/components/providers/workspace-provider";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Textarea } from "@/components/ui/textarea";
import { ApiError } from "@/lib/api-client";
import type { Workspace, WorkspaceType } from "@/types/workspace";

interface WorkspaceFormErrors {
  name?: string;
  type?: string;
  description?: string;
}

const WORKSPACE_TYPE_OPTIONS: Array<{
  value: WorkspaceType;
  label: string;
  hint: string;
}> = [
  {
    value: "PERSONAL",
    label: "Personal",
    hint: "Pengelolaan keuangan pribadi untuk satu individu.",
  },
  {
    value: "FAMILY",
    label: "Family",
    hint: "Pengelolaan anggaran dan pembukuan keuangan keluarga.",
  },
  {
    value: "SHARED",
    label: "Shared",
    hint: "Ruang kerja bersama untuk kebutuhan kolaboratif.",
  },
];

interface WorkspaceFormProps {
  mode: "create" | "edit";
  initialWorkspace?: Workspace | null;
  onSuccess?: (workspace: Workspace) => void;
  onCancel?: () => void;
}

export function WorkspaceForm({
  mode,
  initialWorkspace = null,
  onSuccess,
  onCancel,
}: WorkspaceFormProps) {
  const { createWorkspace, updateWorkspace } = useWorkspace();

  const [name, setName] = React.useState(initialWorkspace?.name ?? "");
  const [type, setType] = React.useState<WorkspaceType>(
    initialWorkspace?.type ?? "PERSONAL",
  );
  const [description, setDescription] = React.useState(
    initialWorkspace?.description ?? "",
  );
  const [isSubmitting, setIsSubmitting] = React.useState(false);
  const [fieldErrors, setFieldErrors] = React.useState<WorkspaceFormErrors>(
    {},
  );
  const [formError, setFormError] = React.useState<string | null>(null);

  React.useEffect(() => {
    setName(initialWorkspace?.name ?? "");
    setType(initialWorkspace?.type ?? "PERSONAL");
    setDescription(initialWorkspace?.description ?? "");
    setFieldErrors({});
    setFormError(null);
  }, [initialWorkspace]);

  const validateClient = (): boolean => {
    const errors: WorkspaceFormErrors = {};
    const trimmedName = name.trim();

    if (!trimmedName) {
      errors.name = "Nama workspace wajib diisi.";
    } else if (trimmedName.length < 2) {
      errors.name = "Nama workspace minimal 2 karakter.";
    }

    if (!type) {
      errors.type = "Tipe workspace wajib dipilih.";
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
        description: description.trim() === "" ? null : description.trim(),
      };

      const saved =
        mode === "edit" && initialWorkspace
          ? await updateWorkspace(initialWorkspace.id, payload)
          : await createWorkspace(payload);

      toast.success(
        mode === "edit"
          ? "Workspace berhasil diperbarui."
          : "Workspace berhasil dibuat dan dipilih sebagai workspace aktif.",
      );

      if (mode === "create") {
        setName("");
        setType("PERSONAL");
        setDescription("");
      }

      onSuccess?.(saved);
    } catch (error) {
      if (error instanceof ApiError) {
        const nextErrors: WorkspaceFormErrors = {};
        if (error.errors.name?.[0]) {
          nextErrors.name = error.errors.name[0];
        }
        if (error.errors.type?.[0]) {
          nextErrors.type = error.errors.type[0];
        }
        if (error.errors.description?.[0]) {
          nextErrors.description = error.errors.description[0];
        }
        setFieldErrors(nextErrors);
        setFormError(error.message);
      } else {
        setFormError("Tidak dapat terhubung ke server. Silakan coba kembali.");
      }
    } finally {
      setIsSubmitting(false);
    }
  };

  return (
    <form onSubmit={handleSubmit} className="space-y-4" noValidate>
      {formError ? (
        <Alert variant="destructive">
          <AlertCircle className="h-4 w-4" />
          <AlertTitle>Gagal menyimpan workspace</AlertTitle>
          <AlertDescription>{formError}</AlertDescription>
        </Alert>
      ) : null}

      <FormFieldWrapper
        id={`workspace-name-${mode}`}
        label="Nama Workspace"
        required
        error={fieldErrors.name}
      >
        <Input
          id={`workspace-name-${mode}`}
          type="text"
          placeholder="Contoh: Keuangan Pribadi"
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
        id={`workspace-type-${mode}`}
        label="Tipe Workspace"
        required
        error={fieldErrors.type}
      >
        <Select
          value={type}
          onValueChange={(value) => {
            setType(value as WorkspaceType);
            if (fieldErrors.type) {
              setFieldErrors((prev) => ({ ...prev, type: undefined }));
            }
          }}
          disabled={isSubmitting}
        >
          <SelectTrigger
            id={`workspace-type-${mode}`}
            invalid={Boolean(fieldErrors.type)}
          >
            <SelectValue placeholder="Pilih tipe workspace" />
          </SelectTrigger>
          <SelectContent>
            {WORKSPACE_TYPE_OPTIONS.map((option) => (
              <SelectItem key={option.value} value={option.value}>
                <span>{option.label}</span>
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        <p className="text-xs text-muted-foreground">
          {
            WORKSPACE_TYPE_OPTIONS.find((opt) => opt.value === type)
              ?.hint
          }
        </p>
      </FormFieldWrapper>

      <FormFieldWrapper
        id={`workspace-description-${mode}`}
        label="Deskripsi"
        hint="Opsional. Jelaskan tujuan atau cakupan pencatatan workspace ini."
        error={fieldErrors.description}
      >
        <Textarea
          id={`workspace-description-${mode}`}
          placeholder="Contoh: Pembukuan pemasukan dan pengeluaran harian pribadi"
          value={description}
          onChange={(e) => setDescription(e.target.value)}
          invalid={Boolean(fieldErrors.description)}
          disabled={isSubmitting}
          rows={3}
        />
      </FormFieldWrapper>

      <DialogFooter className="pt-2">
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
              <span>Buat Workspace</span>
            </>
          )}
        </Button>
      </DialogFooter>
    </form>
  );
}

interface WorkspaceFormDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  mode?: "create" | "edit";
  workspace?: Workspace | null;
}

export function WorkspaceFormDialog({
  open,
  onOpenChange,
  mode = "create",
  workspace = null,
}: WorkspaceFormDialogProps) {
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>
            {mode === "edit" ? "Ubah Workspace" : "Buat Workspace Baru"}
          </DialogTitle>
          <DialogDescription>
            {mode === "edit"
              ? "Perbarui nama, tipe, atau deskripsi workspace keuangan Anda."
              : "Setiap workspace menjadi ruang pencatatan akuntansi yang terisolasi."}
          </DialogDescription>
        </DialogHeader>

        <WorkspaceForm
          mode={mode}
          initialWorkspace={workspace}
          onSuccess={() => onOpenChange(false)}
          onCancel={() => onOpenChange(false)}
        />
      </DialogContent>
    </Dialog>
  );
}
