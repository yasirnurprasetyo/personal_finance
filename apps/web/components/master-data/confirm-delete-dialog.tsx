"use client";

import * as React from "react";
import { AlertCircle, AlertTriangle, Loader2, Trash2 } from "lucide-react";
import { toast } from "sonner";
import { useAuth } from "@/components/providers/auth-provider";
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
import { ApiError } from "@/lib/api-client";

interface ConfirmDeleteDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  description: string;
  warningText?: string;
  confirmLabel?: string;
  onConfirm: () => Promise<string | void>;
}

export function ConfirmDeleteDialog({
  open,
  onOpenChange,
  title,
  description,
  warningText = "Tindakan ini akan menghapus data secara permanen jika belum digunakan pada transaksi.",
  confirmLabel = "Ya, Hapus",
  onConfirm,
}: ConfirmDeleteDialogProps) {
  const { refreshUser } = useAuth();
  const [isDeleting, setIsDeleting] = React.useState(false);
  const [errorMessage, setErrorMessage] = React.useState<string | null>(null);

  React.useEffect(() => {
    if (open) {
      setErrorMessage(null);
    }
  }, [open]);

  const handleConfirm = async () => {
    setIsDeleting(true);
    setErrorMessage(null);

    try {
      const successMessage = await onConfirm();
      toast.success(successMessage ?? "Data berhasil dihapus.");
      onOpenChange(false);
    } catch (error) {
      if (error instanceof ApiError) {
        if (error.status === 401) {
          await refreshUser();
        }
        const firstFieldError = Object.values(error.errors).flat()[0];
        const message = firstFieldError || error.message;
        setErrorMessage(message);
        toast.error(message);
      } else {
        const message = "Gagal menghapus data. Silakan coba kembali.";
        setErrorMessage(message);
        toast.error(message);
      }
    } finally {
      setIsDeleting(false);
    }
  };

  return (
    <Dialog
      open={open}
      onOpenChange={(nextOpen) => {
        if (!isDeleting) {
          onOpenChange(nextOpen);
        }
      }}
    >
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
          <DialogDescription>{description}</DialogDescription>
        </DialogHeader>

        <div className="space-y-3">
          {errorMessage ? (
            <Alert variant="destructive">
              <AlertCircle className="h-4 w-4" />
              <AlertTitle>Penghapusan ditolak</AlertTitle>
              <AlertDescription>{errorMessage}</AlertDescription>
            </Alert>
          ) : null}

          <Alert variant="warning">
            <AlertTriangle className="h-4 w-4" />
            <AlertTitle>Konfirmasi Penghapusan</AlertTitle>
            <AlertDescription>{warningText}</AlertDescription>
          </Alert>
        </div>

        <DialogFooter>
          <Button
            type="button"
            variant="outline"
            disabled={isDeleting}
            onClick={() => onOpenChange(false)}
          >
            Batal
          </Button>
          <Button
            type="button"
            variant="destructive"
            disabled={isDeleting}
            onClick={() => void handleConfirm()}
          >
            {isDeleting ? (
              <>
                <Loader2 className="h-4 w-4 animate-spin" />
                <span>Menghapus...</span>
              </>
            ) : (
              <>
                <Trash2 className="h-4 w-4" />
                <span>{confirmLabel}</span>
              </>
            )}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
