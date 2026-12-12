"use client";

import * as React from "react";
import { AlertCircle, AlertTriangle, Loader2, Trash2 } from "lucide-react";
import { toast } from "sonner";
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
import { ApiError, removeWorkspaceMemberRequest } from "@/lib/api-client";
import { WORKSPACE_ROLE_META } from "@/lib/roles";
import type { WorkspaceMember } from "@/types/workspace";

interface RemoveMemberDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  workspaceId: string;
  workspaceName: string;
  member: WorkspaceMember | null;
  onSuccess: () => Promise<void>;
}

export function RemoveMemberDialog({
  open,
  onOpenChange,
  workspaceId,
  workspaceName,
  member,
  onSuccess,
}: RemoveMemberDialogProps) {
  const [isRemoving, setIsRemoving] = React.useState(false);
  const [errorMessage, setErrorMessage] = React.useState<string | null>(null);

  React.useEffect(() => {
    if (open) {
      setErrorMessage(null);
    }
  }, [open]);

  if (!member) {
    return null;
  }

  const memberName = member.user?.name ?? member.user_id;

  const handleConfirm = async () => {
    setIsRemoving(true);
    setErrorMessage(null);
    try {
      await removeWorkspaceMemberRequest(workspaceId, member.id);
      toast.success(`"${memberName}" berhasil dihapus dari workspace.`);
      await onSuccess();
      onOpenChange(false);
    } catch (error) {
      const message =
        error instanceof ApiError
          ? error.message
          : "Gagal menghapus anggota workspace.";
      setErrorMessage(message);
      toast.error(message);
    } finally {
      setIsRemoving(false);
    }
  };

  return (
    <Dialog
      open={open}
      onOpenChange={(nextOpen) => {
        if (!isRemoving) {
          onOpenChange(nextOpen);
        }
      }}
    >
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Hapus Anggota Workspace</DialogTitle>
          <DialogDescription>
            Anda akan menghapus{" "}
            <span className="font-semibold text-foreground">{memberName}</span>{" "}
            ({WORKSPACE_ROLE_META[member.role].label}) dari workspace{" "}
            <span className="font-semibold text-foreground">
              {workspaceName}
            </span>
            .
          </DialogDescription>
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
            <AlertTitle>Akses workspace akan dicabut</AlertTitle>
            <AlertDescription>
              Setelah dihapus, pengguna ini tidak lagi dapat mengakses data,
              pembukuan, atau laporan apa pun di dalam workspace{" "}
              <span className="font-medium">{workspaceName}</span>.
            </AlertDescription>
          </Alert>
        </div>

        <DialogFooter>
          <Button
            type="button"
            variant="outline"
            disabled={isRemoving}
            onClick={() => onOpenChange(false)}
          >
            Batal
          </Button>
          <Button
            type="button"
            variant="destructive"
            disabled={isRemoving}
            onClick={() => void handleConfirm()}
          >
            {isRemoving ? (
              <>
                <Loader2 className="h-4 w-4 animate-spin" />
                <span>Menghapus...</span>
              </>
            ) : (
              <>
                <Trash2 className="h-4 w-4" />
                <span>Ya, Hapus Anggota</span>
              </>
            )}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
