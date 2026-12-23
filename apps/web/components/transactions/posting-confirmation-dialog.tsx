"use client";

import * as React from "react";
import { AlertCircle, AlertTriangle, CheckCircle2, Loader2 } from "lucide-react";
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

interface PostingConfirmationDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title?: string;
  description: string;
  summaryItems?: Array<{ label: string; value: string }>;
  confirmLabel?: string;
  onConfirm: () => Promise<string | void>;
}

export function PostingConfirmationDialog({
  open,
  onOpenChange,
  title = "Konfirmasi Posting",
  description,
  summaryItems = [],
  confirmLabel = "Ya, Posting Sekarang",
  onConfirm,
}: PostingConfirmationDialogProps) {
  const { refreshUser } = useAuth();
  const [isPosting, setIsPosting] = React.useState(false);
  const [errorMessage, setErrorMessage] = React.useState<string | null>(null);

  React.useEffect(() => {
    if (open) {
      setErrorMessage(null);
    }
  }, [open]);

  const handleConfirm = async () => {
    if (isPosting) {
      return;
    }

    setIsPosting(true);
    setErrorMessage(null);

    try {
      const successMessage = await onConfirm();
      toast.success(successMessage ?? "Berhasil diposting.");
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
        const message = "Gagal melakukan posting. Silakan coba kembali.";
        setErrorMessage(message);
        toast.error(message);
      }
    } finally {
      setIsPosting(false);
    }
  };

  return (
    <Dialog
      open={open}
      onOpenChange={(nextOpen) => {
        if (!isPosting) {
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
              <AlertTitle>Posting ditolak</AlertTitle>
              <AlertDescription>{errorMessage}</AlertDescription>
            </Alert>
          ) : null}

          {summaryItems.length > 0 ? (
            <dl className="grid grid-cols-1 gap-2 rounded-lg border border-border bg-muted/30 p-3 text-sm sm:grid-cols-2">
              {summaryItems.map((item) => (
                <div key={item.label}>
                  <dt className="text-xs text-muted-foreground">{item.label}</dt>
                  <dd className="font-medium text-foreground">{item.value}</dd>
                </div>
              ))}
            </dl>
          ) : null}

          <Alert variant="warning">
            <AlertTriangle className="h-4 w-4" />
            <AlertTitle>Data Setelah Posting Bersifat Tetap</AlertTitle>
            <AlertDescription>
              Setelah diposting, transaksi maupun jurnal yang terbentuk tidak
              dapat diubah atau dihapus secara langsung. Koreksi hanya dapat
              dilakukan melalui mekanisme pembalikan jurnal.
            </AlertDescription>
          </Alert>
        </div>

        <DialogFooter>
          <Button
            type="button"
            variant="outline"
            disabled={isPosting}
            onClick={() => onOpenChange(false)}
          >
            Batal
          </Button>
          <Button
            type="button"
            disabled={isPosting}
            onClick={() => void handleConfirm()}
          >
            {isPosting ? (
              <>
                <Loader2 className="h-4 w-4 animate-spin" />
                <span>Memposting...</span>
              </>
            ) : (
              <>
                <CheckCircle2 className="h-4 w-4" />
                <span>{confirmLabel}</span>
              </>
            )}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
